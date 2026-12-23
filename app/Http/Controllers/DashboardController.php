<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Admin\LogController;
use App\Models\Asset;
use App\Models\AuditLog;
use App\Models\Inventory;
use App\Models\InventoryAction;
use App\Models\User;
use App\Models\WorkflowAction;
use App\Models\WorkflowRequest;
use App\Models\WorkflowTask;
use App\Workflow\Definitions;
use App\Workflow\RequestPresenter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * One dashboard, cards chosen by permission (so a custom role gets the right cards too):
 *
 *   quick_links, tasks  everyone
 *   my_requests         may raise any request
 *   stock               stock.request or stock.verify (their station's reorder / expiring / forecast / activity)
 *   team                has people reporting to them (their requests, their overdue tasks)
 *   assets              asset.inspect (waiting for inspection, recent inspections)
 *   logs                logs.view (latest lines in their scope)
 *   owner               roles.manage (totals, requests per process this month, no receiver, slowest to act)
 *
 * The demo builds the same JSON in demo-admin.js.
 */
class DashboardController extends Controller
{
    private const ACTIVITY_PER_PAGE = 8;

    /** Dashboard page (shell; the script fills it from data()). */
    public function view(): View
    {
        return view('dashboard.dashboard');
    }

    public function data(Request $request): JsonResponse
    {
        $user = $request->user();
        $presenter = app(RequestPresenter::class);
        $cards = $this->cards($user);
        $station = $user->station ?: null;

        $data = [
            'cards' => $cards,
            'tasks' => $this->tasks($user),
        ];

        if (in_array('my_requests', $cards, true)) {
            $data['my_requests'] = WorkflowRequest::with('requester.role')->where('requested_by', $user->id)->latest('id')->limit(4)->get()
                ->map(fn ($row) => $presenter->summary($row, $user))->values();
        }

        if (in_array('stock', $cards, true) || in_array('owner', $cards, true)) {
            // A station user sees their station's stock; the owner and people without a station see everything.
            $atStation = fn (Builder $query) => $query->when($station, fn ($inner) => $inner->where('station', $station));
            $lowStock = $atStation(Inventory::lowStock())->orderByRaw('quantity * 1.0 / reorder_level')->get();
            $expiring = $atStation(Inventory::expiringSoon())->orderBy('expiration_date')->get();
            $activity = InventoryAction::with('inventory')
                ->where('created_at', '>=', now()->subDays(7))
                ->when($station, fn ($query) => $query->whereHas('inventory', fn ($inner) => $inner->where('station', $station)))
                ->latest()
                ->paginate(self::ACTIVITY_PER_PAGE);

            $data += [
                'station' => $station,
                'totals' => [
                    'items' => Inventory::count(),
                    'low_stock' => Inventory::lowStock()->count(),
                    'expiring_soon' => Inventory::expiringSoon()->count(),
                    'movements_this_week' => InventoryAction::where('created_at', '>=', now()->subDays(7))->count(),
                ],
                'categories' => collect(Inventory::CATEGORIES)
                    ->mapWithKeys(fn ($category) => [$category => Inventory::where('category', $category)->count()]),
                'low_stock' => $lowStock,
                'expiring' => $expiring,
                'forecast' => $this->forecast($station),
                'activity' => [
                    'items' => $activity->items(),
                    'meta' => ['current_page' => $activity->currentPage(), 'last_page' => $activity->lastPage(), 'total' => $activity->total()],
                ],
            ];
        }

        if (in_array('team', $cards, true)) {
            $data['team'] = $this->team($user);
        }
        if (in_array('assets', $cards, true)) {
            $data['assets'] = $this->assets();
        }
        if (in_array('logs', $cards, true)) {
            $visible = $user->visibleUserIds();
            $data['logs'] = AuditLog::when($visible !== null, fn ($query) => $query->whereIn('user_id', $visible))
                ->orderByDesc('occurred_at')->orderByDesc('id')->limit(6)->get()
                ->map(fn (AuditLog $log) => [
                    'id' => $log->id, 'occurred_at' => $log->occurred_at->toIso8601String(), 'summary' => $log->summary,
                    'user_name' => $log->user_name, 'group_label' => LogController::GROUPS[$log->group] ?? $log->group,
                ]);
        }
        if (in_array('owner', $cards, true)) {
            $data['owner'] = $this->owner($user);
        }

        return response()->json($data);
    }

    /** @return array<int, string> */
    private function cards(User $user): array
    {
        $cards = ['quick_links', 'tasks'];
        $raises = collect(Definitions::processes())->pluck('raise')->unique();
        if ($raises->contains(fn ($permission) => $user->hasPermission($permission))) {
            $cards[] = 'my_requests';
        }
        if ($user->hasPermission('stock.request') || $user->hasPermission('stock.verify')) {
            $cards[] = 'stock';
        }
        if ($user->staff()->exists()) {
            $cards[] = 'team';
        }
        if ($user->hasPermission('asset.inspect')) {
            $cards[] = 'assets';
        }
        if ($user->hasPermission('logs.view')) {
            $cards[] = 'logs';
        }
        if ($user->hasPermission('roles.manage')) {
            $cards[] = 'owner';
        }

        return $cards;
    }

    /** Requests where the signed-in user holds an open task (count, overdue count, the oldest five). */
    private function tasks(User $user): array
    {
        $presenter = app(RequestPresenter::class);
        $rows = RequestController::waitingFor(WorkflowRequest::with('requester.role', 'tasks.user'), $user)->oldest('id')->get()
            ->map(fn ($row) => $presenter->summary($row, $user));

        return [
            'total' => $rows->count(),
            'overdue' => $rows->filter(fn ($row) => $row['my_task']['overdue'] ?? false)->count(),
            'items' => $rows->take(5)->values(),
        ];
    }

    /** Requests raised by people below this user, and open tasks of theirs that are overdue. */
    private function team(User $user): array
    {
        $ids = $user->teamIds();
        $presenter = app(RequestPresenter::class);
        $counts = WorkflowRequest::whereIn('requested_by', $ids)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $overdue = WorkflowTask::with('user', 'request')->whereIn('user_id', $ids)->open()->where('due_at', '<', now())->oldest('due_at')->limit(6)->get()
            ->map(fn (WorkflowTask $task) => [
                'request_id' => $task->workflow_request_id,
                'ref_no' => $task->request->ref_no,
                'process_label' => config("workflows.processes.{$task->request->process}.label"),
                'step_label' => $task->step === null ? 'Resubmit' : (collect($task->request->processConfig()['steps'])->firstWhere('code', $task->step)['label'] ?? $task->step),
                'user_name' => $task->user->name,
                'due_at' => $task->due_at->toIso8601String(),
                'overdue_days' => max(1, (int) ceil($task->due_at->diffInHours(now()) / 24)),
            ]);

        return [
            'people' => count($ids),
            'counts' => collect(WorkflowRequest::OPEN)->merge([WorkflowRequest::APPROVED, WorkflowRequest::REJECTED, WorkflowRequest::CANCELLED])
                ->mapWithKeys(fn ($status) => [$status => (int) ($counts[$status] ?? 0)]),
            'requests' => WorkflowRequest::with('requester.role', 'tasks.user')->whereIn('requested_by', $ids)->whereIn('status', WorkflowRequest::OPEN)
                ->latest('id')->limit(5)->get()->map(fn ($row) => $presenter->summary($row, $user))->values(),
            'overdue_tasks' => $overdue->values(),
        ];
    }

    /** For the inspector: assets waiting for an inspection, and the latest inspections. */
    private function assets(): array
    {
        return [
            'waiting' => Asset::where('status', 'disposal_pending')->orderBy('name')->limit(6)->get()
                ->map(fn (Asset $asset) => ['id' => $asset->id, 'tag' => $asset->tag, 'name' => $asset->name, 'station' => $asset->station]),
            'recent' => WorkflowAction::with('request')->where('step', 'inspect')->where('decision', 'approved')->latest('id')->limit(5)->get()
                ->map(fn (WorkflowAction $action) => [
                    'request_id' => $action->workflow_request_id, 'ref_no' => $action->request?->ref_no, 'summary' => $action->request?->summary,
                    'user_name' => $action->user_name, 'remark' => $action->remark, 'created_at' => $action->created_at?->toIso8601String(),
                ]),
        ];
    }

    /** For the owner: this month's requests per process, steps nobody can receive, and who is slowest to act. */
    private function owner(User $user): array
    {
        $presenter = app(RequestPresenter::class);
        $monthCounts = WorkflowRequest::where('created_at', '>=', now()->startOfMonth())->selectRaw('process, count(*) as total')->groupBy('process')->pluck('total', 'process');
        $pending = WorkflowRequest::with('requester.role', 'tasks.user')->where('status', WorkflowRequest::PENDING)->get();
        $slowest = WorkflowTask::with('user')->open()->get()->groupBy('user_id')
            ->map(fn ($tasks) => [
                'user_name' => $tasks->first()->user->name,
                'open' => $tasks->count(),
                'overdue' => $tasks->filter->isOverdue()->count(),
                'oldest_days' => $tasks->max(fn (WorkflowTask $task) => $task->ageDays()),
            ])
            ->sortByDesc('oldest_days')->take(5)->values();

        return [
            'per_process' => collect(Definitions::processes())->map(fn ($config, $code) => ['code' => $code, 'label' => $config['label'], 'count' => (int) ($monthCounts[$code] ?? 0)])->values(),
            'no_receiver' => $pending->map(fn ($row) => $presenter->summary($row, $user))->filter(fn ($row) => $row['no_receiver'])->values(),
            'slowest' => $slowest,
            'people' => ['active' => User::where('active', true)->count(), 'inactive' => User::where('active', false)->count()],
        ];
    }

    /**
     * This month's forecast per item and how many days the stock lasts at that rate.
     * "Reorder suggested" when it lasts less than a week. Same rule as the demo (demo-workflow.js).
     */
    private function forecast(?string $station): array
    {
        $period = now()->format('Y-m');

        return Inventory::with(['forecasts' => fn ($query) => $query->where('period', $period)])
            ->when($station, fn ($query) => $query->where('station', $station))->get()
            ->filter(fn ($item) => $item->forecasts->isNotEmpty())
            ->map(function ($item) {
                $monthly = $item->forecasts->first()->quantity;
                $days = $monthly > 0 ? (int) floor($item->quantity / ($monthly / 30)) : null;

                return [
                    'id' => $item->id, 'name' => $item->name, 'unit' => $item->unit, 'quantity' => $item->quantity,
                    'forecast' => $monthly, 'days_left' => $days, 'reorder' => $days !== null && $days < 7,
                    'image_url' => $item->image_url,
                ];
            })
            ->sortBy(fn ($row) => $row['days_left'] ?? PHP_INT_MAX)->take(6)->values()->all();
    }
}
