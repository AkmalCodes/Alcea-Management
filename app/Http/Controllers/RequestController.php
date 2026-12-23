<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\WorkflowRequest;
use App\Workflow\RequestMessages;
use App\Workflow\RequestPresenter;
use App\Workflow\WorkflowService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Requests: "Waiting for me" (tasks), "My requests" and "All", a detail page with the route
 * and history, and the actions (approve / return / reject, cancel, resubmit).
 */
class RequestController extends Controller
{
    private const PER_PAGE = 10;

    public function __construct(private WorkflowService $workflow, private RequestPresenter $presenter) {}

    public function index(): View
    {
        return view('requests.index');
    }

    public function show(WorkflowRequest $workflowRequest): View
    {
        return view('requests.show', ['requestId' => $workflowRequest->id]);
    }

    /** One tab of the list: tasks (I can act), mine (I raised), all (everyone, for people who approve things). */
    public function list(Request $request): JsonResponse
    {
        $user = $request->user();
        $tab = $request->query('tab', 'tasks');
        $status = $request->query('status');
        $query = WorkflowRequest::with('requester.role', 'tasks.user')->latest('id');

        $rows = match ($tab) {
            'mine' => $query->where('requested_by', $user->id)->get(),
            'all' => self::seesAll($user) ? $query->get() : collect(),
            default => self::waitingFor($query, $user)->get(),
        };
        if ($status && in_array($status, ['pending', 'returned', 'approved', 'rejected', 'cancelled'], true)) {
            $rows = $rows->where('status', $status);
        }

        $page = max(1, (int) $request->query('page', 1));
        $total = $rows->count();
        $lastPage = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min($page, $lastPage);
        $slice = $rows->values()->slice(($page - 1) * self::PER_PAGE, self::PER_PAGE);

        return response()->json([
            'items' => $slice->map(fn ($row) => $this->presenter->summary($row, $user))->values(),
            'meta' => [
                'current_page' => $page, 'last_page' => $lastPage, 'per_page' => self::PER_PAGE, 'total' => $total,
                'from' => $total ? ($page - 1) * self::PER_PAGE + 1 : null,
                'to' => $total ? ($page - 1) * self::PER_PAGE + $slice->count() : null,
            ],
            'counts' => $this->counts($user),
            'sees_all' => self::seesAll($user),
        ]);
    }

    /** Badge numbers for the menu. */
    public function counts(User $user): array
    {
        return [
            'tasks' => self::waitingFor(WorkflowRequest::query(), $user)->count(),
            'returned' => WorkflowRequest::where('requested_by', $user->id)->where('status', WorkflowRequest::RETURNED)->count(),
            // Same number as the Open tab of the Tasks page (red badge on the Tasks menu entry).
            'open_tasks' => \App\Models\WorkflowTask::where('user_id', $user->id)->open()->count(),
        ];
    }

    /** Pending requests where the user holds an open task on the current step. */
    public static function waitingFor(\Illuminate\Database\Eloquent\Builder $query, User $user): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where('status', WorkflowRequest::PENDING)->whereHas('tasks', fn ($tasks) => $tasks
            ->where('user_id', $user->id)
            ->where('status', \App\Models\WorkflowTask::OPEN)
            ->whereColumn('workflow_tasks.step', 'workflow_requests.current_step'));
    }

    public function countsJson(Request $request): JsonResponse
    {
        return response()->json($this->counts($request->user()));
    }

    public function data(Request $request, WorkflowRequest $workflowRequest): JsonResponse
    {
        $this->authorizeView($request->user(), $workflowRequest);

        return response()->json(['request' => $this->presenter->detail($workflowRequest->load('actions', 'requester.role'), $request->user())]);
    }

    public function act(Request $request, WorkflowRequest $workflowRequest): JsonResponse
    {
        $validated = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'return', 'reject'])],
            'remark' => ['nullable', 'string', 'max:1000'],
            'fields' => ['nullable', 'array'],
            'photo' => ['nullable', 'file'],
        ]);
        $updated = $this->workflow->act($workflowRequest, $request->user(), $validated['decision'], $validated['remark'] ?? null,
            $validated['fields'] ?? [], $request->file('photo'));

        return $this->respond($request, $updated, $validated['decision']);
    }

    public function cancel(Request $request, WorkflowRequest $workflowRequest): JsonResponse
    {
        $validated = $request->validate(['remark' => ['nullable', 'string', 'max:1000']]);

        return $this->respond($request, $this->workflow->cancel($workflowRequest, $request->user(), $validated['remark'] ?? null), 'cancel');
    }

    /** Returned to the requester: send it round again, with a new amount for stock requests. */
    public function resubmit(Request $request, WorkflowRequest $workflowRequest): JsonResponse
    {
        $validated = $request->validate([
            'remark' => ['nullable', 'string', 'max:1000'],
            'amount' => ['nullable', 'numeric', 'gt:0', 'max:999999'],
        ]);
        $revised = [];
        if (isset($validated['amount']) && in_array($workflowRequest->process, ['stock_in', 'stock_out', 'stock_count'], true)) {
            $revised = $this->revisedStock($workflowRequest, (float) $validated['amount']);
        }

        return $this->respond($request, $this->workflow->resubmit($workflowRequest, $request->user(), $validated['remark'] ?? null, $revised), 'resubmit');
    }

    // ------------------------------------------------------------------

    /** Anyone with an approving permission (or the owner) sees every request; others see their own and their tasks. */
    public static function seesAll(User $user): bool
    {
        return collect(['stock.verify', 'stock.approve', 'asset.assess', 'asset.inspect', 'asset.approve', 'roles.manage'])
            ->contains(fn ($permission) => $user->hasPermission($permission));
    }

    private function authorizeView(User $user, WorkflowRequest $request): void
    {
        abort_unless(self::seesAll($user) || $request->requested_by === $user->id || $this->workflow->canAct($request, $user), 403, 'You cannot see this request.');
    }

    private function respond(Request $request, WorkflowRequest $updated, string $decision): JsonResponse
    {
        $detail = $this->presenter->detail($updated->load('actions', 'requester.role'), $request->user());

        return response()->json(['message' => RequestMessages::acted($detail, $decision), 'request' => $detail]);
    }

    private function revisedStock(WorkflowRequest $request, float $amount): array
    {
        $item = \App\Models\Inventory::findOrFail($request->subject_id);
        $amount = round($amount, 2);
        $payload = $request->payload;
        $unit = $item->unit;

        if ($request->process === 'stock_count') {
            $payload['counted'] = $amount;
            $payload['before'] = $item->quantity;

            return ['payload' => $payload, 'value' => abs($amount - $item->quantity) * $item->unit_cost,
                'summary' => "{$item->name} counted: {$amount} {$unit} (was {$item->quantity})"];
        }

        $payload['change'] = $request->process === 'stock_in' ? $amount : -$amount;

        return ['payload' => $payload, 'value' => $amount * $item->unit_cost,
            'summary' => sprintf('%s %s%s %s', $item->name, $request->process === 'stock_in' ? '+' : '−', $amount, $unit)];
    }
}
