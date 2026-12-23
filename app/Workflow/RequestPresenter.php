<?php

namespace App\Workflow;

use App\Models\Asset;
use App\Models\Inventory;
use App\Models\Setting;
use App\Models\User;
use App\Models\WorkflowRequest;
use App\Models\WorkflowTask;
use App\Support\Permissions;

/**
 * A request as the screens need it (same shape as presentRequest() in public/js/demo-workflow.js):
 * labels, the route with the state of every step, its tasks (who it is waiting for, due, overdue),
 * the history, and what the signed-in user may do with it.
 */
class RequestPresenter
{
    public function __construct(private WorkflowService $workflow) {}

    public function summary(WorkflowRequest $request, User $viewer): array
    {
        $config = $request->processConfig();
        $current = $request->currentStepConfig();
        $request->loadMissing('tasks.user');
        $waiting = $this->openOnCurrentStep($request);
        $mine = $request->tasks->first(fn (WorkflowTask $task) => $task->user_id === $viewer->id && $task->status === WorkflowTask::OPEN
            && ($task->step === null || $task->step === $request->current_step));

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
            'waiting_for' => $waiting->map(fn (WorkflowTask $task) => $task->user->name)->sort()->values()->all(),
            // Pending but nobody holds a task (everyone who could receive it is inactive or the setup names no one).
            'no_receiver' => $request->status === WorkflowRequest::PENDING && $waiting->isEmpty(),
            'my_task' => $mine ? $this->task($mine) : null,
            'requester' => ['id' => $request->requester->id, 'name' => $request->requester->name],
            'created_at' => $request->created_at?->toISOString(),
            'decided_at' => $request->decided_at?->toISOString(),
            'can_act' => $request->status === WorkflowRequest::PENDING && $mine !== null && $mine->step !== null,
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
            'tasks' => $request->tasks->map(fn (WorkflowTask $task) => [
                ...$this->task($task),
                'step_label' => $task->step ? ($labels[$task->step] ?? $task->step) : 'Resubmit',
                'user_name' => $task->user->name,
            ])->all(),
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
            'step_form' => $request->status === WorkflowRequest::PENDING ? ($request->currentStepConfig()['form'] ?? null) : null,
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

    /** One task as the screens show it (same shape in the demo). */
    public function task(WorkflowTask $task): array
    {
        return [
            'id' => $task->id,
            'step' => $task->step,
            'status' => $task->status,
            'due_at' => $task->due_at?->toISOString(),
            'overdue' => $task->isOverdue(),
            'age_days' => $task->ageDays(),
            'acted_at' => $task->acted_at?->toISOString(),
            'closed_reason' => $task->closed_reason,
            'created_at' => $task->created_at?->toISOString(),
        ];
    }

    private function openOnCurrentStep(WorkflowRequest $request): \Illuminate\Support\Collection
    {
        if ($request->status !== WorkflowRequest::PENDING) {
            return collect();
        }

        return $request->tasks->filter(fn (WorkflowTask $task) => $task->status === WorkflowTask::OPEN && $task->step === $request->current_step)->values();
    }
}
