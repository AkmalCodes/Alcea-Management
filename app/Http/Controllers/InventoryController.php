<?php

namespace App\Http\Controllers;

use App\Http\Requests\InventoryRequest;
use App\Models\Inventory;
use App\Models\WorkflowRequest;
use App\Support\Uploads;
use App\Workflow\RequestMessages;
use App\Workflow\RequestPresenter;
use App\Workflow\WorkflowService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class InventoryController extends Controller
{
    private const PER_PAGE = 10;

    /**
     * Every change to stock or items is raised as a request (config/workflows.json) and applied
     * when its last step is approved; WorkflowService decides the route and who may act.
     */
    public function __construct(private WorkflowService $workflow) {}

    /**
     * Inventory list. The page itself is a shell; the scripts ask for the rows as JSON
     * (same URL, AJAX), so filters, search and paging never reload the page.
     */
    public function index(Request $request): View|JsonResponse
    {
        if (! $request->expectsJson()) {
            return view('inventory.inventory_view');
        }

        $query = Inventory::query()->withCount('openRequests')->orderBy('name');

        $category = strtolower((string) $request->query('category', 'all'));
        if (in_array($category, Inventory::CATEGORIES, true)) {
            $query->where('category', $category);
        }

        $search = trim((string) $request->query('search', ''));
        if ($search !== '') {
            // Escape % and _ so a search for "70%" means the text, not a wildcard.
            // "!" as the escape character works the same in MySQL and SQLite.
            $like = '%'.preg_replace('/[!%_]/', '!$0', $search).'%';
            $query->where(function ($inner) use ($like) {
                foreach (['name', 'supplier_name', 'storage_location'] as $column) {
                    $inner->orWhereRaw("$column LIKE ? ESCAPE '!'", [$like]);
                }
            });
        }

        match ($request->query('stock')) {
            'low' => $query->lowStock(),
            'expiring' => $query->expiringSoon(),
            default => null,
        };

        $page = $query->paginate(self::PER_PAGE)->withQueryString();

        return response()->json([
            'items' => $page->items(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
                'from' => $page->firstItem(),
                'to' => $page->lastItem(),
            ],
        ]);
    }

    /** Item detail page (shell; the script loads the item and its history). */
    public function show(Inventory $inventory): View
    {
        return view('inventory.inventory_viewitem', ['itemId' => $inventory->id]);
    }

    /** One item, its stock history (newest first), its forecast and its open requests. */
    public function data(Request $request, Inventory $inventory): JsonResponse
    {
        $presenter = app(RequestPresenter::class);

        return response()->json([
            'item' => $inventory,
            'history' => $inventory->actions()->latest()->limit(50)->get(),
            'forecast' => $inventory->forecasts->map(fn ($row) => ['period' => $row->period, 'quantity' => $row->quantity]),
            'usage' => $this->monthlyUsage($inventory),
            'open_requests' => $inventory->openRequests()->with('requester')->latest('id')->get()
                ->map(fn ($open) => $presenter->summary($open, $request->user())),
        ]);
    }

    /** New item: raised as a request; the item appears once the request is approved. */
    public function store(InventoryRequest $request): JsonResponse
    {
        $data = $this->withoutFileFields($request->validated());
        if ($request->hasFile('image')) {
            $data['image'] = Uploads::store($request->file('image'));
        }

        $workflowRequest = $this->workflow->raise($request->user(), 'item_create', [
            'station' => $data['station'],
            'summary' => "New item: {$data['name']} ({$this->amount($data['quantity'], $data['unit'])})",
            'value' => $data['quantity'] * ($data['unit_cost'] ?? 0),
            'payload' => ['data' => $data],
        ]);

        return $this->respond($workflowRequest, $request, 201);
    }

    /** Edit: only the fields that changed go into the request. Stock levels change through in / out / count. */
    public function update(InventoryRequest $request, Inventory $inventory): JsonResponse
    {
        $data = $this->withoutFileFields($request->validated());
        unset($data['quantity']);
        if ($request->hasFile('image')) {
            $data['image'] = Uploads::store($request->file('image'));
        } elseif ($request->boolean('remove_image')) {
            $data['image'] = null;
        }

        $changes = [];
        foreach ($data as $field => $value) {
            $before = $field === 'expiration_date' ? $inventory->expiration_date?->toDateString() : $inventory->getAttribute($field);
            if ((string) $before !== (string) $value && ! (is_numeric($before) && is_numeric($value) && (float) $before === (float) $value)) {
                $changes[$field] = ['from' => $before, 'to' => $value];
            }
        }
        if (! $changes) {
            throw ValidationException::withMessages(['name' => 'Nothing was changed.']);
        }

        // Worth of the change: a new unit cost re-values the stock on hand.
        $value = isset($changes['unit_cost']) ? abs((float) $changes['unit_cost']['to'] - (float) $changes['unit_cost']['from']) * $inventory->quantity : 0;

        $workflowRequest = $this->workflow->raise($request->user(), 'item_update', [
            'station' => $data['station'] ?? $inventory->station,
            'subject_type' => 'item',
            'subject_id' => $inventory->id,
            'summary' => "Edit {$inventory->name}: ".implode(', ', array_map(fn ($field) => str_replace('_', ' ', $field), array_keys($changes))),
            'value' => $value,
            'payload' => ['changes' => $changes],
        ], $inventory);

        return $this->respond($workflowRequest, $request);
    }

    /** Stock in / out from the + / − buttons (received a delivery, used some, wasted some). */
    public function adjust(Request $request, Inventory $inventory): JsonResponse
    {
        $this->workflow->authorizeRaise($request->user(), 'stock_in');
        $validated = $request->validate([
            'change' => ['required', 'numeric', 'not_in:0', 'min:-999999', 'max:999999'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);
        $change = round((float) $validated['change'], 2);
        $reason = $validated['reason'] ?? ($change > 0 ? 'Stock received' : 'Stock used');

        $workflowRequest = $this->workflow->raise($request->user(), $change > 0 ? 'stock_in' : 'stock_out', [
            'station' => $inventory->station,
            'subject_type' => 'item',
            'subject_id' => $inventory->id,
            'summary' => sprintf('%s %s%s', $inventory->name, $change > 0 ? '+' : '−', $this->amount(abs($change), $inventory->unit)),
            'value' => abs($change) * $inventory->unit_cost,
            'payload' => ['change' => $change, 'reason' => $reason],
        ], $inventory);

        return $this->respond($workflowRequest, $request);
    }

    /** Stock count: what is really on the shelf. The difference is applied when approved. */
    public function count(Request $request, Inventory $inventory): JsonResponse
    {
        $this->workflow->authorizeRaise($request->user(), 'stock_count');
        $validated = $request->validate([
            'counted' => ['required', 'numeric', 'min:0', 'max:999999'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);
        $counted = round((float) $validated['counted'], 2);
        if ($counted == $inventory->quantity) {
            throw ValidationException::withMessages(['counted' => 'The count matches the stock already. Nothing to change.']);
        }

        $workflowRequest = $this->workflow->raise($request->user(), 'stock_count', [
            'station' => $inventory->station,
            'subject_type' => 'item',
            'subject_id' => $inventory->id,
            'summary' => "{$inventory->name} counted: {$this->amount($counted, $inventory->unit)} (was {$this->amount($inventory->quantity, '')})",
            'value' => abs($counted - $inventory->quantity) * $inventory->unit_cost,
            'payload' => ['counted' => $counted, 'before' => $inventory->quantity, 'reason' => $validated['reason'] ?? 'Stock count'],
        ], $inventory);

        return $this->respond($workflowRequest, $request);
    }

    /** Delete: a request; once approved the item is soft deleted (its history stays on the dashboard). */
    public function destroy(Request $request, Inventory $inventory): JsonResponse
    {
        $this->workflow->authorizeRaise($request->user(), 'item_delete');
        $validated = $request->validate(['reason' => ['nullable', 'string', 'max:255']]);

        $workflowRequest = $this->workflow->raise($request->user(), 'item_delete', [
            'station' => $inventory->station,
            'subject_type' => 'item',
            'subject_id' => $inventory->id,
            'summary' => "Delete {$inventory->name}",
            'payload' => ['reason' => $validated['reason'] ?? 'Item deleted'],
        ], $inventory);

        return $this->respond($workflowRequest, $request);
    }

    // ------------------------------------------------------------------

    /** One answer for every request: what happened, the request, and the item as it is now. */
    private function respond(WorkflowRequest $workflowRequest, Request $request, int $status = 200): JsonResponse
    {
        $summary = app(RequestPresenter::class)->summary($workflowRequest, $request->user());
        $item = $workflowRequest->subject_type === 'item' ? Inventory::withTrashed()->find($workflowRequest->subject_id) : null;

        return response()->json([
            'message' => RequestMessages::raised($summary),
            'request' => $summary,
            'item' => $item,
        ], $status);
    }

    /** Usage (stock out) per month for the last 12 full months, for the chart on the item page. */
    private function monthlyUsage(Inventory $inventory): array
    {
        $start = now()->startOfMonth()->subMonthsNoOverflow(12);
        $totals = $inventory->actions()
            ->where('action_type', 'adjusted')->where('quantity_changed', '<', 0)
            ->where('created_at', '>=', $start)->where('created_at', '<', now()->startOfMonth())
            ->get(['quantity_changed', 'created_at'])
            ->groupBy(fn ($action) => $action->created_at->format('Y-m'))
            ->map(fn ($group) => round(-$group->sum('quantity_changed'), 2));

        return collect(range(12, 1))->map(function ($monthsAgo) use ($totals) {
            $period = now()->startOfMonth()->subMonthsNoOverflow($monthsAgo)->format('Y-m');

            return ['period' => $period, 'quantity' => $totals[$period] ?? 0];
        })->all();
    }

    private function amount(float $quantity, string $unit): string
    {
        return trim(rtrim(rtrim(number_format($quantity, 2, '.', ''), '0'), '.').' '.$unit);
    }

    private function withoutFileFields(array $data): array
    {
        unset($data['image'], $data['remove_image']);
        $data['reorder_level'] ??= 0;
        $data['unit_cost'] ??= 0;

        return $data;
    }
}
