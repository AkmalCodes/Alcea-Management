<?php

namespace App\Http\Controllers;

use App\Models\Inventory;
use App\Models\InventoryAction;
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
}
