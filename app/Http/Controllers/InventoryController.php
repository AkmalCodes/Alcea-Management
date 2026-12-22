<?php

namespace App\Http\Controllers;

use App\Http\Requests\InventoryRequest;
use App\Models\Inventory;
use App\Models\InventoryAction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\View\View;

class InventoryController extends Controller
{
    private const PER_PAGE = 10;

    /** Uploaded item photos live here, under public/, so they are served directly. */
    private const UPLOAD_DIR = 'uploads/items';

    /**
     * Inventory list. The page itself is a shell; the scripts ask for the rows as JSON
     * (same URL, AJAX), so filters, search and paging never reload the page.
     */
    public function index(Request $request): View|JsonResponse
    {
        if (! $request->expectsJson()) {
            return view('inventory.inventory_view');
        }

        $query = Inventory::query()->orderBy('name');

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

    /** One item plus its stock history, newest first. Used by the edit form and the detail page. */
    public function data(Inventory $inventory): JsonResponse
    {
        return response()->json([
            'item' => $inventory,
            'history' => $inventory->actions()->latest()->limit(50)->get(),
        ]);
    }

    public function store(InventoryRequest $request): JsonResponse
    {
        $data = $this->withoutFileFields($request->validated());

        if ($request->hasFile('image')) {
            $data['image'] = $this->storeImage($request->file('image'));
        }

        $item = DB::transaction(function () use ($data, $request) {
            $item = Inventory::create($data);
            $this->recordAction($item, 'added', $item->quantity, 'New item', $request);

            return $item;
        });

        return response()->json([
            'message' => "{$item->name} added to inventory.",
            'item' => $item->fresh(),
        ], 201);
    }

    public function update(InventoryRequest $request, Inventory $inventory): JsonResponse
    {
        $data = $this->withoutFileFields($request->validated());
        $oldImage = $inventory->image;

        if ($request->hasFile('image')) {
            $data['image'] = $this->storeImage($request->file('image'));
        } elseif ($request->boolean('remove_image')) {
            $data['image'] = null;
        }

        DB::transaction(function () use ($inventory, $data, $request) {
            $oldQuantity = $inventory->quantity;
            $inventory->update($data);

            // Before: this wrote action_type "update", which the table does not allow, so every
            // quantity change from the edit form failed. "adjusted" + the real difference instead.
            $difference = round($inventory->quantity - $oldQuantity, 2);
            if ($difference != 0) {
                $this->recordAction($inventory, 'adjusted', $difference, 'Edited stock count', $request);
            }
        });

        if (array_key_exists('image', $data) && $oldImage && $oldImage !== $inventory->image) {
            $this->deleteImage($oldImage);
        }

        return response()->json([
            'message' => "{$inventory->name} updated.",
            'item' => $inventory->fresh(),
        ]);
    }

    /** Quick stock movement from the + / − buttons: received a delivery, used some, wasted some. */
    public function adjust(Request $request, Inventory $inventory): JsonResponse
    {
        $validated = $request->validate([
            'change' => ['required', 'numeric', 'not_in:0', 'min:-999999', 'max:999999'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $change = round((float) $validated['change'], 2);
        if ($inventory->quantity + $change < 0) {
            return response()->json([
                'message' => "Only {$inventory->quantity} {$inventory->unit} in stock.",
                'errors' => ['change' => ["Only {$inventory->quantity} {$inventory->unit} in stock."]],
            ], 422);
        }

        DB::transaction(function () use ($inventory, $change, $validated, $request) {
            $inventory->update(['quantity' => $inventory->quantity + $change]);
            $reason = $validated['reason'] ?? ($change > 0 ? 'Stock received' : 'Stock used');
            $this->recordAction($inventory, 'adjusted', $change, $reason, $request);
        });

        return response()->json([
            'message' => sprintf('%s: %s%s %s.', $inventory->name, $change > 0 ? '+' : '', $change, $inventory->unit),
            'item' => $inventory->fresh(),
        ]);
    }

    /** Soft delete: the item disappears from the list but its history stays on the dashboard. */
    public function destroy(Request $request, Inventory $inventory): JsonResponse
    {
        DB::transaction(function () use ($inventory, $request) {
            $this->recordAction($inventory, 'removed', -$inventory->quantity, 'Item deleted', $request);
            $inventory->delete();
        });

        return response()->json(['message' => "{$inventory->name} deleted."]);
    }

    private function recordAction(Inventory $item, string $type, float $change, string $reason, Request $request): void
    {
        InventoryAction::create([
            'inventory_id' => $item->id,
            'action_type' => $type,
            'quantity_changed' => $change,
            'reason_for_action' => $reason,
            'performed_by' => $request->user()?->name,
        ]);
    }

    private function withoutFileFields(array $data): array
    {
        unset($data['image'], $data['remove_image']);
        $data['reorder_level'] ??= 0;

        return $data;
    }

    private function storeImage(UploadedFile $file): string
    {
        File::ensureDirectoryExists(public_path(self::UPLOAD_DIR));
        // Random name: time() alone clashed when two photos were saved in the same second.
        $name = Str::random(20).'.'.$file->extension();
        $file->move(public_path(self::UPLOAD_DIR), $name);

        return self::UPLOAD_DIR.'/'.$name;
    }

    private function deleteImage(string $path): void
    {
        // Only ever delete inside the upload folder.
        if (str_starts_with($path, self::UPLOAD_DIR.'/')) {
            File::delete(public_path($path));
        }
    }
}
