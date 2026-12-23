<?php

namespace App\Workflow;

use App\Models\Asset;
use App\Models\Inventory;
use App\Models\Setting;
use App\Models\User;
use App\Models\WorkflowRequest;
use App\Support\Permissions;

/**
 * A request as the screens need it (same shape as presentRequest() in public/js/demo-workflow.js):
 * labels, the route with the state of every step, who it is waiting for, the history, and what
 * the signed-in user may do with it.
 */
class RequestPresenter
{
    private ?\Illuminate\Support\Collection $team = null;

    public function __construct(private WorkflowService $workflow) {}

    public function summary(WorkflowRequest $request, User $viewer): array
    {
        $config = $request->processConfig();
        $current = $request->currentStepConfig();

        return [
            'id' => $request->id,
            'ref_no' => $request->ref_no,
            'process' => $request->process,
            'process_label' => $config['label'],
            'status' => $request->status,
            'station' => $request->station,
            'station_label' => $request->station ? (Permissions::stations()[$request->station] ?? $request->station) : null,
            'subject_type' => $request->subject_type,
            'subject_id' => $request->subject_id,
            'summary' => $request->summary,
            'value' => $request->value,
            'current_step' => $request->current_step,
            'current_step_label' => $current['label'] ?? null,
            'waiting_for' => array_map(fn (User $user) => $user->name, $this->workflow->actors($request, $this->team())),
            'requester' => ['id' => $request->requester->id, 'name' => $request->requester->name],
            'created_at' => $request->created_at?->toISOString(),
            'decided_at' => $request->decided_at?->toISOString(),
            'can_act' => $this->workflow->canAct($request, $viewer),
        ];
    }

    public function detail(WorkflowRequest $request, User $viewer): array
    {
        $config = $request->processConfig();
        $labels = collect($config['steps'])->pluck('label', 'code');
        $isRequester = $request->requested_by === $viewer->id;

        return [
            ...$this->summary($request, $viewer),
            'payload' => $request->payload,
            'subject_name' => $this->subjectName($request),
            'steps' => $this->steps($request),
            'approval_limit' => Setting::approvalLimit(),
            'actions' => $request->actions->map(fn ($action) => [
                'step' => $action->step,
                'step_label' => $action->step ? ($labels[$action->step] ?? $action->step) : null,
                'decision' => $action->decision,
                'user_name' => $action->user_name,
                'role_name' => $action->role_name,
                'remark' => $action->remark,
                'fields' => $action->fields,
                'created_at' => $action->created_at?->toISOString(),
            ])->all(),
            'can_cancel' => $isRequester && $request->isOpen(),
            'can_resubmit' => $isRequester && $request->status === WorkflowRequest::RETURNED,
            // Extra fields the current step asks for (the screen shows the matching form).
            'step_form' => $request->status === WorkflowRequest::PENDING ? match ("{$request->process}.{$request->current_step}") {
                'asset_damage.assess' => 'assess',
                'asset_disposal.inspect' => 'inspect',
                'asset_disposal.complete' => 'complete',
                default => null,
            } : null,
        ];
    }

    /** Every step of the process with its state: done, auto, current, waiting, rejected, returned or not_needed. */
    private function steps(WorkflowRequest $request): array
    {
        $actions = $request->actions;
        // Only the actions since the last raise / resubmit count for the current round.
        $roundStart = $actions->filter(fn ($action) => in_array($action->decision, ['raised', 'resubmitted'], true))->keys()->last() ?? 0;
        $round = $actions->slice($roundStart);

        return array_map(function (array $step) use ($request, $round) {
            $last = $round->where('step', $step['code'])->last();
            $state = match (true) {
                ! in_array($step['code'], $request->route, true) => 'not_needed',
                $last?->decision === 'auto' => 'auto',
                $last?->decision === 'approved' => 'done',
                $last?->decision === 'rejected' => 'rejected',
                $last?->decision === 'returned' => 'returned',
                $request->current_step === $step['code'] => 'current',
                default => 'waiting',
            };

            return ['code' => $step['code'], 'label' => $step['label'], 'state' => $state, 'when' => $step['when']];
        }, $request->processConfig()['steps']);
    }

    private function subjectName(WorkflowRequest $request): ?string
    {
        return match ($request->subject_type) {
            'item' => Inventory::withTrashed()->find($request->subject_id)?->name,
            'asset' => ($asset = Asset::find($request->subject_id)) ? "{$asset->name} ({$asset->tag})" : null,
            default => null,
        };
    }

    private function team(): \Illuminate\Support\Collection
    {
        return $this->team ??= User::with('role')->orderBy('name')->get();
    }
}
