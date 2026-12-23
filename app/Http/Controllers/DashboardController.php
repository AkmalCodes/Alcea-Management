<?php

namespace App\Http\Controllers;

use App\Models\Inventory;
use App\Models\InventoryAction;
use App\Models\WorkflowRequest;
use App\Workflow\RequestPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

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
        $lowStock = Inventory::lowStock()->orderByRaw('quantity * 1.0 / reorder_level')->get();
        $expiring = Inventory::expiringSoon()->orderBy('expiration_date')->get();

        $activity = InventoryAction::with('inventory')
            ->where('created_at', '>=', now()->subDays(7))
            ->latest()
            ->paginate(self::ACTIVITY_PER_PAGE);

        return response()->json([
            'totals' => [
                'items' => Inventory::count(),
                'low_stock' => $lowStock->count(),
                'expiring_soon' => $expiring->count(),
                'movements_this_week' => $activity->total(),
            ],
            'categories' => collect(Inventory::CATEGORIES)
                ->mapWithKeys(fn ($category) => [$category => Inventory::where('category', $category)->count()]),
            'low_stock' => $lowStock,
            'expiring' => $expiring,
            'tasks' => $this->tasks($request),
            'my_requests' => WorkflowRequest::with('requester.role')->where('requested_by', $request->user()->id)->latest('id')->limit(4)->get()
                ->map(fn ($row) => app(RequestPresenter::class)->summary($row, $request->user()))->values(),
            'forecast' => $this->forecast(),
            'activity' => [
                'items' => $activity->items(),
                'meta' => [
                    'current_page' => $activity->currentPage(),
                    'last_page' => $activity->lastPage(),
                    'total' => $activity->total(),
                ],
            ],
        ]);
    }

    /** Requests where the signed-in user holds an open task (count, overdue count, the oldest five). */
    private function tasks(Request $request): array
    {
        $presenter = app(RequestPresenter::class);
        $rows = RequestController::waitingFor(WorkflowRequest::with('requester.role', 'tasks.user'), $request->user())->oldest('id')->get()
            ->map(fn ($row) => $presenter->summary($row, $request->user()));

        return [
            'total' => $rows->count(),
            'overdue' => $rows->filter(fn ($row) => $row['my_task']['overdue'] ?? false)->count(),
            'items' => $rows->take(5)->values(),
        ];
    }

    /**
     * This month's forecast per item and how many days the stock lasts at that rate.
     * "Reorder suggested" when it lasts less than a week. Same rule as the demo (demo-workflow.js).
     */
    private function forecast(): array
    {
        $period = now()->format('Y-m');

        return Inventory::with(['forecasts' => fn ($query) => $query->where('period', $period)])->get()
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
