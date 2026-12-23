<?php

namespace App\Http\Controllers;

use App\Models\WorkflowRequest;
use App\Models\WorkflowTask;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Tasks inbox: every workflow task given to the signed-in user. Tabs: open, overdue (open and past due),
 * done (done or closed, newest first). The request page is where the user acts on one.
 */
class TaskController extends Controller
{
    public const PER_PAGE = 15;

    public const TABS = ['open', 'overdue', 'done'];

    public function view(): View
    {
        return view('tasks.index');
    }

    public function data(Request $request): JsonResponse
    {
        $fields = $request->validate(['tab' => ['nullable', 'in:'.implode(',', self::TABS)], 'page' => ['nullable', 'integer', 'min:1']]);
        $tab = $fields['tab'] ?? 'open';
        $user = $request->user();

        $page = $this->query($user->id, $tab)->with('request.requester')->paginate(self::PER_PAGE);

        return response()->json([
            'tab' => $tab,
            'items' => collect($page->items())->map(fn (WorkflowTask $task) => $this->present($task)),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(),
                'total' => $page->total(), 'from' => $page->firstItem(), 'to' => $page->lastItem()],
            'counts' => collect(self::TABS)->mapWithKeys(fn ($name) => [$name => $this->query($user->id, $name)->count()]),
        ]);
    }

    private function query(int $userId, string $tab)
    {
        $query = WorkflowTask::where('user_id', $userId);

        return match ($tab) {
            'overdue' => $query->open()->where('due_at', '<', now())->oldest('due_at'),
            'done' => $query->whereIn('status', [WorkflowTask::DONE, WorkflowTask::CLOSED])->orderByDesc('updated_at')->orderByDesc('id'),
            default => $query->open()->orderBy('due_at'),
        };
    }

    private function present(WorkflowTask $task): array
    {
        /** @var WorkflowRequest $request */
        $request = $task->request;
        $step = $task->step === null ? null : collect($request->processConfig()['steps'])->firstWhere('code', $task->step);

        return [
            'id' => $task->id,
            'status' => $task->status,
            'step' => $task->step,
            'step_label' => $task->step === null ? 'Resubmit' : ($step['label'] ?? $task->step),
            'due_at' => $task->due_at?->toIso8601String(),
            'overdue' => $task->isOverdue(),
            'age_days' => $task->ageDays(),
            'acted_at' => $task->acted_at?->toIso8601String(),
            'closed_reason' => $task->closed_reason,
            'created_at' => $task->created_at?->toIso8601String(),
            'request' => [
                'id' => $request->id,
                'ref_no' => $request->ref_no,
                'process_label' => config("workflows.processes.{$request->process}.label"),
                'summary' => $request->summary,
                'status' => $request->status,
                'requester' => $request->requester->name,
                'station' => $request->station,
            ],
        ];
    }
}
