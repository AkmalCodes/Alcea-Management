<?php

namespace App\Workflow;

use App\Support\Audit;
use App\Models\Asset;
use App\Models\Inventory;
use App\Models\InventoryAction;
use App\Models\WorkflowRequest;
use App\Support\Uploads;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * What each process does to the café's data: checks when raised, extra fields some steps need,
 * the change made when the last step is approved, and the clean-up when a request is closed
 * without approval. The demo's copy is public/js/demo-workflow.js.
 */
class Effects
{
    /** Checked when a request is raised (and again when applied). */
    public function check(string $process, array $payload, ?object $subject): void
    {
        match ($process) {
            'stock_out' => $this->checkStock($subject, $payload['change']),
            'asset_damage' => $subject->status === 'active' ? null : $this->fail('asset', 'Only an active asset can be reported damaged.'),
            'asset_disposal' => in_array($subject->status, ['active', 'damaged'], true)
                ? null : $this->fail('asset', 'This asset is already being disposed of.'),
            default => null,
        };
    }

    /** Side effects the moment a request is raised. */
    public function onRaise(WorkflowRequest $request): void
    {
        if (in_array($request->process, ['asset_damage', 'asset_disposal'], true)) {
            $asset = Asset::findOrFail($request->subject_id);
            $request->payload = [...$request->payload, 'previous_status' => $asset->status];
            $request->save();
            $asset->update(['status' => $request->process === 'asset_damage' ? 'damaged' : 'disposal_pending']);
            $this->audit($request, 'asset.status', "{$asset->name} marked {$asset->status}", $asset, ['status' => $request->payload['previous_status']], ['status' => $asset->status]);
        }
    }

    /**
     * Fields a step needs before it can be approved (validated and cleaned).
     *
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    public function stepFields(WorkflowRequest $request, string $step, array $fields, ?string $remark, ?UploadedFile $photo): array
    {
        $key = "{$request->process}.{$step}";

        if ($key === 'asset_damage.assess') {
            $clean = Validator::make($fields, [
                'outcome' => ['required', Rule::in(['repair', 'write_off'])],
            ], ['outcome.required' => 'Choose repair or write off.'])->validate();

            return ['outcome' => $clean['outcome']];
        }

        if ($key === 'asset_disposal.inspect' && blank($remark)) {
            $this->fail('remark', 'Write what you found when you inspected the asset.');
        }

        if ($key === 'asset_disposal.complete') {
            $method = $fields['method'] ?? null;
            $clean = Validator::make([...$fields, 'remark' => $remark, 'photo' => $photo], [
                'method' => ['required', Rule::in(array_keys(Asset::DISPOSAL_METHODS))],
                'sale_price' => [Rule::requiredIf($method === 'sell'), 'nullable', 'numeric', 'min:0', 'max:10000000'],
                'receipt_no' => [Rule::requiredIf($method === 'sell'), 'nullable', 'string', 'max:60'],
                'recipient' => [Rule::requiredIf($method === 'donate'), 'nullable', 'string', 'max:255'],
                'remark' => [Rule::requiredIf(in_array($method, ['scrap', 'trade_in'], true)), 'nullable', 'string', 'max:1000'],
                'photo' => ['required', 'image', 'max:4096'],
            ], [
                'sale_price.required' => 'Enter the sale price.',
                'receipt_no.required' => 'Enter the receipt number.',
                'recipient.required' => 'Who received the asset?',
                'remark.required' => 'Add a remark about how it was disposed of.',
                'photo.required' => 'Attach a photo as proof.',
            ])->validate();

            return array_filter([
                'method' => $clean['method'],
                'sale_price' => isset($clean['sale_price']) ? round((float) $clean['sale_price'], 2) : null,
                'receipt_no' => $clean['receipt_no'] ?? null,
                'recipient' => $clean['recipient'] ?? null,
                'photo' => Uploads::store($photo, Uploads::PROOFS),
            ], fn ($value) => $value !== null);
        }

        return [];
    }

    /** The change itself, after the last step. Runs inside the approval's transaction. */
    public function apply(WorkflowRequest $request): void
    {
        $payload = $request->payload;
        $by = $request->requester->name;
        $note = fn (string $text) => "{$text} · {$request->ref_no}";

        switch ($request->process) {
            case 'stock_in':
            case 'stock_out':
                $item = Inventory::findOrFail($request->subject_id);
                $this->checkStock($item, $payload['change']);
                $before = $item->quantity;
                $item->update(['quantity' => round($item->quantity + $payload['change'], 2)]);
                $this->audit($request, 'stock.moved', sprintf('%s %+g %s (%s)', $item->name, $payload['change'], $item->unit, $payload['reason'] ?: 'no reason'), $item, ['quantity' => $before], ['quantity' => $item->quantity]);
                $this->log($item, 'adjusted', $payload['change'], $note($payload['reason']), $by);
                break;

            case 'stock_count':
                $item = Inventory::findOrFail($request->subject_id);
                $difference = round($payload['counted'] - $item->quantity, 2);
                $before = $item->quantity;
                $item->update(['quantity' => $payload['counted']]);
                $this->audit($request, 'stock.moved', sprintf('%s counted %g %s (%+g)', $item->name, $payload['counted'], $item->unit, $difference), $item, ['quantity' => $before], ['quantity' => $item->quantity]);
                $this->log($item, 'adjusted', $difference, $note($payload['reason'] ?: 'Stock count'), $by);
                break;

            case 'item_create':
                $item = Inventory::create($payload['data']);
                $request->update(['subject_type' => 'item', 'subject_id' => $item->id]);
                $this->log($item, 'added', $item->quantity, $note('New item'), $by);
                $this->audit($request, 'item.created', "New item {$item->name}", $item, null, collect($payload['data'])->except('image')->all());
                break;

            case 'item_update':
                $item = Inventory::findOrFail($request->subject_id);
                $oldImage = $item->image;
                $item->update(array_map(fn ($change) => $change['to'], $payload['changes']));
                $this->audit($request, 'item.updated', "{$item->name} details changed", $item,
                    array_map(fn ($change) => $change['from'] ?? null, $payload['changes']), array_map(fn ($change) => $change['to'], $payload['changes']));
                if (array_key_exists('image', $payload['changes']) && $oldImage !== $item->image) {
                    Uploads::delete($oldImage);
                }
                break;

            case 'item_delete':
                $item = Inventory::findOrFail($request->subject_id);
                $this->log($item, 'removed', -$item->quantity, $note($payload['reason'] ?: 'Item deleted'), $by);
                $this->audit($request, 'item.deleted', "{$item->name} deleted", $item, ['name' => $item->name, 'quantity' => $item->quantity], null);
                $item->delete();
                break;

            case 'asset_register':
                $asset = Asset::create([...$payload['data'], 'tag' => $request->ref_no, 'status' => 'active']);
                $request->update(['subject_type' => 'asset', 'subject_id' => $asset->id]);
                $this->audit($request, 'asset.registered', "Asset {$asset->name} registered as {$asset->tag}", $asset, null, collect($payload['data'])->all());
                break;

            case 'asset_damage':
                $outcome = $this->stepValue($request, 'assess', 'outcome');
                $asset = Asset::findOrFail($request->subject_id);
                $asset->update(['status' => $outcome === 'repair' ? 'active' : 'damaged']);
                $this->audit($request, 'asset.status', "{$asset->name} ".($outcome === 'repair' ? 'repaired, back in use' : 'written off'), $asset, ['status' => 'damaged'], ['status' => $asset->status]);
                break;

            case 'asset_disposal':
                $complete = $request->actions()->where('step', 'complete')->where('decision', 'approved')->latest('id')->first();
                $asset = Asset::findOrFail($request->subject_id);
                $asset->update([
                    'status' => 'disposed',
                    'disposal' => [...$complete->fields, 'remark' => $complete->remark, 'date' => now()->toDateString(), 'ref_no' => $request->ref_no],
                ]);
                $this->audit($request, 'asset.disposed', "{$asset->name} disposed ({$complete->fields['method']})", $asset, ['status' => 'disposal_pending'], ['status' => 'disposed', 'method' => $complete->fields['method']]);
                break;
        }
    }

    /** Rejected or cancelled: undo what raising did. */
    public function onClose(WorkflowRequest $request): void
    {
        $payload = $request->payload;
        if (in_array($request->process, ['asset_damage', 'asset_disposal'], true) && isset($payload['previous_status'])) {
            $asset = Asset::find($request->subject_id);
            if ($asset) {
                $before = $asset->status;
                $asset->update(['status' => $payload['previous_status']]);
                $this->audit($request, 'asset.status', "{$asset->name} back to {$asset->status} ({$request->status})", $asset, ['status' => $before], ['status' => $asset->status]);
            }
        }
        if ($request->process === 'item_create') {
            Uploads::delete($payload['data']['image'] ?? null);
        }
        if ($request->process === 'item_update') {
            Uploads::delete($payload['changes']['image']['to'] ?? null);
        }
    }

    // ------------------------------------------------------------------

    private function checkStock(?Inventory $item, float $change): void
    {
        if ($item && $item->quantity + $change < 0) {
            $this->fail('change', "Only {$item->quantity} {$item->unit} in stock.");
        }
    }

    private function stepValue(WorkflowRequest $request, string $step, string $field): mixed
    {
        $action = $request->actions()->where('step', $step)->where('decision', 'approved')->latest('id')->first();

        return $action?->fields[$field] ?? null;
    }

    private function log(Inventory $item, string $type, float $change, string $reason, string $by): void
    {
        InventoryAction::create([
            'inventory_id' => $item->id,
            'action_type' => $type,
            'quantity_changed' => $change,
            'reason_for_action' => $reason,
            'performed_by' => $by,
        ]);
    }

    private function audit(WorkflowRequest $request, string $event, string $text, ?object $subject, ?array $before, ?array $after): void
    {
        Audit::record($event, "{$text} · {$request->ref_no}", subject: $subject, before: $before, after: $after,
            reference: $request->ref_no, station: $request->station);
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
