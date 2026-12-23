<?php

namespace App\Workflow;

use App\Support\Audit;
use App\Models\Setting;
use App\Models\User;
use App\Models\WorkflowAction;
use App\Models\WorkflowRequest;
use App\Models\WorkflowTask;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Raises requests and moves them through their steps:
 *   raise -> (automatic steps) -> step 1 -> step 2 ... -> applied
 * with approve / return / reject on each step, cancel and resubmit for the requester.
 * Which steps are automatic and who receives each step is decided by Rules (shared with the demo).
 * Every receiver of a step gets a task; the first to act completes it and the other tasks close.
 * Only a user holding an open task on the current step may act.
 */
class WorkflowService
{
    public function __construct(private Effects $effects) {}

    /**
     * @param  array{station: ?string, subject_type?: ?string, subject_id?: ?int, summary: string, value?: float, payload: array}  $data
     */
    public function raise(User $user, string $process, array $data, ?object $subject = null): WorkflowRequest
    {
        $this->authorizeRaise($user, $process);
        $this->effects->check($process, $data['payload'], $subject);

        return DB::transaction(function () use ($user, $process, $data) {
            $version = Definitions::published($process);
            $config = Definitions::process($process, $version);
            $value = round((float) ($data['value'] ?? 0), 2);
            $request = WorkflowRequest::create([
                'ref_no' => $this->nextReference($config['prefix']),
                'process' => $process,
                'workflow_version_id' => $version->id,
                'status' => WorkflowRequest::PENDING,
                'station' => $data['station'],
                'subject_type' => $data['subject_type'] ?? null,
                'subject_id' => $data['subject_id'] ?? null,
                'summary' => $data['summary'],
                'value' => $value,
                'payload' => $data['payload'],
                'route' => array_column(Rules::route($config, $value, Setting::approvalLimit()), 'code'),
                'requested_by' => $user->id,
            ]);
            $this->log($request, null, 'raised', $user, $data['payload']['reason'] ?? null);
            $this->effects->onRaise($request);
            $this->advance($request, 0);

            return $request->fresh();
        });
    }

    /** Called first by the controllers, so a role without the permission gets 403 before any form checks. */
    public function authorizeRaise(User $user, string $process): void
    {
        $config = config("workflows.processes.$process");
        if (! $user->hasPermission($config['raise'])) {
            throw new AuthorizationException("Your role cannot raise \"{$config['label']}\" requests.");
        }
    }

    /** approve / return / reject the current step. */
    public function act(WorkflowRequest $request, User $user, string $decision, ?string $remark, array $fields = [], ?UploadedFile $photo = null): WorkflowRequest
    {
        if ($request->status !== WorkflowRequest::PENDING) {
            throw ValidationException::withMessages(['request' => 'This request is not waiting for anyone.']);
        }
        $step = $request->currentStepConfig();
        $task = $this->openTask($request, $user);
        if ($step === null || $task === null) {
            throw new AuthorizationException('You cannot act on this step.');
        }
        if (in_array($decision, ['reject', 'return'], true) && blank($remark)) {
            throw ValidationException::withMessages(['remark' => $decision === 'reject' ? 'Say why you reject it.' : 'Say what needs changing.']);
        }

        return DB::transaction(function () use ($request, $user, $decision, $remark, $fields, $photo, $step, $task) {
            if ($decision === 'approve') {
                $clean = $this->effects->stepFields($request, $step['code'], $fields, $remark, $photo);
                $this->finishTask($task, "Done by {$user->name}");
                $this->log($request, $step['code'], 'approved', $user, $remark, $clean ?: null);
                $this->advance($request, array_search($step['code'], $request->route, true) + 1);
            } elseif ($decision === 'return') {
                $this->finishTask($task, "Returned by {$user->name}");
                $this->log($request, $step['code'], 'returned', $user, $remark);
                $request->update(['status' => WorkflowRequest::RETURNED, 'current_step' => null]);
                // The requester's turn: fix and resubmit (or cancel).
                $this->giveTask($request, $request->requester, null, Definitions::DEFAULT_DUE_DAYS);
            } else {
                $this->finishTask($task, "Rejected by {$user->name}");
                $this->log($request, $step['code'], 'rejected', $user, $remark);
                $this->close($request, WorkflowRequest::REJECTED);
            }

            return $request->fresh();
        });
    }

    public function cancel(WorkflowRequest $request, User $user, ?string $remark = null): WorkflowRequest
    {
        $this->requireRequester($request, $user);
        if (! $request->isOpen()) {
            throw ValidationException::withMessages(['request' => 'Only an open request can be cancelled.']);
        }

        return DB::transaction(function () use ($request, $user, $remark) {
            $this->closeOpenTasks($request, 'Cancelled by the requester');
            $this->log($request, null, 'cancelled', $user, $remark);
            $this->close($request, WorkflowRequest::CANCELLED);

            return $request->fresh();
        });
    }

    /** A returned request goes round again, from the first step (with an optional new amount for stock requests). */
    public function resubmit(WorkflowRequest $request, User $user, ?string $remark, array $revised = []): WorkflowRequest
    {
        $this->requireRequester($request, $user);
        if ($request->status !== WorkflowRequest::RETURNED) {
            throw ValidationException::withMessages(['request' => 'Only a returned request can be resubmitted.']);
        }

        return DB::transaction(function () use ($request, $user, $remark, $revised) {
            if ($revised) {
                $request->fill($revised);
                $this->effects->check($request->process, $request->payload, $this->subjectOf($request));
            }
            $request->fill([
                'status' => WorkflowRequest::PENDING,
                'route' => array_column(Rules::route($request->processConfig(), $request->value, Setting::approvalLimit()), 'code'),
            ])->save();
            WorkflowTask::where('workflow_request_id', $request->id)->whereNull('step')->open()
                ->update(['status' => WorkflowTask::DONE, 'acted_at' => now()]);
            $this->log($request, null, 'resubmitted', $user, $remark);
            $this->advance($request, 0);

            return $request->fresh();
        });
    }

    /** Users holding an open task on the request's current step (for "waiting for ..."). */
    public function actors(WorkflowRequest $request, iterable $users): array
    {
        if ($request->status !== WorkflowRequest::PENDING) {
            return [];
        }
        $holders = WorkflowTask::where('workflow_request_id', $request->id)->where('step', $request->current_step)
            ->open()->pluck('user_id')->all();

        return collect($users)->filter(fn (User $user) => in_array($user->id, $holders, true))->values()->all();
    }

    public function canAct(WorkflowRequest $request, User $user): bool
    {
        return $this->openTask($request, $user) !== null;
    }

    public function asRuleUser(User $user): array
    {
        return ['id' => $user->id, 'permissions' => $user->permissionCodes(), 'station' => $user->station];
    }

    // ------------------------------------------------------------------

    /** Log automatic steps, then stop at the first step someone must act on, or apply the change. */
    private function advance(WorkflowRequest $request, int $fromIndex): void
    {
        $steps = $request->steps();
        $result = Rules::nextPending($steps, $fromIndex, $this->asRuleUser($request->requester), $request->station);

        foreach ($result['auto'] as $auto) {
            WorkflowAction::create([
                'workflow_request_id' => $request->id,
                'step' => $auto['code'],
                'decision' => 'auto',
                'user_name' => $request->requester->name,
                'role_name' => $request->requester->role?->role_name,
                'remark' => $auto['reason'],
            ]);
            $this->audit($request, 'workflow.auto', "{$this->stepLabel($request, $auto['code'])} done automatically: {$auto['reason']}", $request->requester);
        }

        if ($result['pending'] === -1) {
            $this->effects->apply($request);
            $request->update(['status' => WorkflowRequest::APPROVED, 'current_step' => null, 'decided_at' => now()]);
            WorkflowAction::create(['workflow_request_id' => $request->id, 'decision' => 'applied', 'remark' => 'Change applied']);
            $this->audit($request, 'workflow.applied', 'Approved and applied');
        } else {
            $step = $steps[$result['pending']];
            $request->update(['status' => WorkflowRequest::PENDING, 'current_step' => $step['code']]);
            $this->assignTasks($request, $step);
        }
    }

    /** One open task for every active user who receives the step (none = "no receiver", shown to the Employer). */
    private function assignTasks(WorkflowRequest $request, array $step): void
    {
        $active = User::with('role')->where('active', true)->get()->keyBy('id');
        $receivers = Rules::receivers(
            $step,
            $active->map(fn (User $user) => $this->asRuleUser($user))->values()->all(),
            $this->asRuleUser($request->requester),
            $request->station,
        );
        foreach ($receivers as $receiver) {
            $this->giveTask($request, $active[$receiver['id']], $step['code'], (int) ($step['due_days'] ?? Definitions::DEFAULT_DUE_DAYS));
        }
    }

    private function giveTask(WorkflowRequest $request, User $user, ?string $step, int $dueDays): WorkflowTask
    {
        $task = WorkflowTask::create([
            'workflow_request_id' => $request->id,
            'step' => $step,
            'user_id' => $user->id,
            'status' => WorkflowTask::OPEN,
            'due_at' => now()->addDays($dueDays),
        ]);
        $this->audit($request, 'task.assigned', "{$this->stepLabel($request, $step)} task given to {$user->name}, due in {$dueDays} days",
            after: ['user' => $user->name, 'step' => $step, 'due_at' => $task->due_at->toIso8601String()]);

        return $task;
    }

    /**
     * Someone was deactivated: their open tasks close, and a step left with nobody gets new receivers
     * (a named-person step falls back to its permission, because inactive users never receive).
     */
    public function userDeactivated(User $user): void
    {
        $tasks = WorkflowTask::with('request')->where('user_id', $user->id)->open()->get();
        foreach ($tasks as $task) {
            $task->update(['status' => WorkflowTask::CLOSED, 'closed_reason' => "{$user->name} was deactivated"]);
            $request = $task->request;
            $this->audit($request, 'task.closed', "{$this->stepLabel($request, $task->step)} task of {$user->name} closed: deactivated");
            $stillOpen = WorkflowTask::where('workflow_request_id', $request->id)->where('step', $request->current_step)->open()->exists();
            if ($request->status === WorkflowRequest::PENDING && $task->step === $request->current_step && ! $stillOpen) {
                $this->assignTasks($request, $request->currentStepConfig());
            }
        }
    }

    /** The user's open task on the current step, or null. */
    private function openTask(WorkflowRequest $request, User $user): ?WorkflowTask
    {
        if ($request->status !== WorkflowRequest::PENDING || $request->current_step === null) {
            return null;
        }

        return WorkflowTask::where('workflow_request_id', $request->id)->where('step', $request->current_step)
            ->where('user_id', $user->id)->open()->first();
    }

    /** The acting receiver's task is done; everyone else's open task on the request closes with the reason. */
    private function finishTask(WorkflowTask $task, string $reason): void
    {
        $task->update(['status' => WorkflowTask::DONE, 'acted_at' => now()]);
        $this->audit($task->request, 'task.done', "{$this->stepLabel($task->request, $task->step)} task done by {$task->user->name}");
        $this->closeOpenTasks($task->request, $reason);
    }

    private function closeOpenTasks(WorkflowRequest $request, string $reason): void
    {
        $open = WorkflowTask::with('user')->where('workflow_request_id', $request->id)->open()->get();
        foreach ($open as $task) {
            $task->update(['status' => WorkflowTask::CLOSED, 'closed_reason' => $reason]);
            $this->audit($request, 'task.closed', "{$this->stepLabel($request, $task->step)} task of {$task->user->name} closed: {$reason}");
        }
    }

    private function stepLabel(WorkflowRequest $request, ?string $step): string
    {
        if ($step === null) {
            return 'Resubmit';
        }

        return collect($request->processConfig()['steps'])->firstWhere('code', $step)['label'] ?? $step;
    }

    /** A transaction-log line about this request (reference and station filled in). */
    private function audit(WorkflowRequest $request, string $event, string $text, ?User $by = null, ?array $after = null): void
    {
        $label = config("workflows.processes.{$request->process}.label");
        Audit::record($event, "{$request->ref_no} {$label}: {$text}", subject: $request, after: $after,
            reference: $request->ref_no, station: $request->station, by: $by);
    }

    private function close(WorkflowRequest $request, string $status): void
    {
        $request->update(['status' => $status, 'current_step' => null, 'decided_at' => now()]);
        $this->effects->onClose($request);
    }

    /** PREFIX/0001/YY: one counter per prefix and year, taken under a lock so two requests never share a number. */
    private function nextReference(string $prefix): string
    {
        $year = (int) now()->format('y');
        DB::table('reference_counters')->insertOrIgnore(['prefix' => $prefix, 'year' => $year, 'last_number' => 0]);
        $counter = DB::table('reference_counters')->where(['prefix' => $prefix, 'year' => $year])->lockForUpdate()->first();
        $number = $counter->last_number + 1;
        DB::table('reference_counters')->where(['prefix' => $prefix, 'year' => $year])->update(['last_number' => $number]);

        return sprintf('%s/%04d/%02d', $prefix, $number, $year);
    }

    private function log(WorkflowRequest $request, ?string $step, string $decision, User $user, ?string $remark, ?array $fields = null): void
    {
        WorkflowAction::create([
            'workflow_request_id' => $request->id,
            'step' => $step,
            'decision' => $decision,
            'user_id' => $user->id,
            'user_name' => $user->name,
            'role_name' => $user->role?->role_name,
            'remark' => $remark ?: null,
            'fields' => $fields,
        ]);
        $text = ucfirst($decision).($step ? " at {$this->stepLabel($request, $step)}" : '').($remark ? " ({$remark})" : '');
        $this->audit($request, "workflow.{$decision}", $text, $user, array_filter(['remark' => $remark ?: null, 'fields' => $fields]) ?: null);
    }

    private function requireRequester(WorkflowRequest $request, User $user): void
    {
        if ($request->requested_by !== $user->id) {
            throw new AuthorizationException('Only the person who raised this request can do that.');
        }
    }

    private function subjectOf(WorkflowRequest $request): ?object
    {
        return match ($request->subject_type) {
            'item' => \App\Models\Inventory::find($request->subject_id),
            'asset' => \App\Models\Asset::find($request->subject_id),
            default => null,
        };
    }
}
