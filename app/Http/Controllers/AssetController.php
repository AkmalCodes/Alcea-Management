<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Support\Permissions;
use App\Workflow\RequestMessages;
use App\Workflow\RequestPresenter;
use App\Workflow\WorkflowService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Assets: register (approved by the owner), report damage (assessed by the station manager)
 * and dispose (inspected, approved, then completed with proof). Every change is a request.
 */
class AssetController extends Controller
{
    private const PER_PAGE = 10;

    public function __construct(private WorkflowService $workflow, private RequestPresenter $presenter) {}

    public function index(Request $request): View|JsonResponse
    {
        if (! $request->expectsJson()) {
            return view('assets.index');
        }

        $query = Asset::query()->orderBy('name');
        $status = $request->query('status');
        if ($status && array_key_exists($status, Asset::STATUSES)) {
            $query->where('status', $status);
        }
        $search = trim((string) $request->query('search', ''));
        if ($search !== '') {
            $like = '%'.preg_replace('/[!%_]/', '!$0', $search).'%';
            $query->where(fn ($inner) => $inner->whereRaw("name LIKE ? ESCAPE '!'", [$like])->orWhereRaw("tag LIKE ? ESCAPE '!'", [$like]));
        }
        $page = $query->paginate(self::PER_PAGE)->withQueryString();

        return response()->json([
            'items' => $page->items(),
            'meta' => [
                'current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(),
                'total' => $page->total(), 'from' => $page->firstItem(), 'to' => $page->lastItem(),
            ],
            'counts' => collect(array_keys(Asset::STATUSES))->mapWithKeys(fn ($code) => [$code => Asset::where('status', $code)->count()]),
        ]);
    }

    public function show(Asset $asset): View
    {
        return view('assets.show', ['assetId' => $asset->id]);
    }

    public function data(Request $request, Asset $asset): JsonResponse
    {
        return response()->json([
            'asset' => $asset,
            'requests' => $asset->requests()->with('requester.role')->get()->map(fn ($row) => $this->presenter->summary($row, $request->user())),
        ]);
    }

    /** Register a new asset: a request the owner approves; the asset gets the request's number as its tag. */
    public function store(Request $request): JsonResponse
    {
        $this->workflow->authorizeRaise($request->user(), 'asset_register');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::in(array_keys(Asset::TYPES))],
            'station' => ['required', Rule::in(array_keys(Permissions::stations()))],
            'purchase_date' => ['nullable', 'date', 'before_or_equal:today'],
            'cost' => ['required', 'numeric', 'min:0', 'max:10000000'],
            'supplier' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
        $data['cost'] = round((float) $data['cost'], 2);

        $workflowRequest = $this->workflow->raise($request->user(), 'asset_register', [
            'station' => $data['station'],
            'summary' => "Register asset: {$data['name']} (RM ".number_format($data['cost'], 2).')',
            'value' => $data['cost'],
            'payload' => ['data' => $data],
        ]);

        return $this->respond($request, $workflowRequest, 201);
    }

    public function damage(Request $request, Asset $asset): JsonResponse
    {
        $this->workflow->authorizeRaise($request->user(), 'asset_damage');
        $validated = $request->validate(['reason' => ['required', 'string', 'max:1000']], ['reason.required' => 'Describe the damage.']);

        $workflowRequest = $this->workflow->raise($request->user(), 'asset_damage', [
            'station' => $asset->station,
            'subject_type' => 'asset',
            'subject_id' => $asset->id,
            'summary' => "Damage: {$asset->name} ({$asset->tag})",
            'payload' => ['reason' => $validated['reason']],
        ], $asset);

        return $this->respond($request, $workflowRequest);
    }

    public function dispose(Request $request, Asset $asset): JsonResponse
    {
        $this->workflow->authorizeRaise($request->user(), 'asset_disposal');
        $validated = $request->validate([
            'method' => ['required', Rule::in(array_keys(Asset::DISPOSAL_METHODS))],
            'reason' => ['required', 'string', 'max:1000'],
        ], ['reason.required' => 'Say why it should be disposed of.']);

        $workflowRequest = $this->workflow->raise($request->user(), 'asset_disposal', [
            'station' => $asset->station,
            'subject_type' => 'asset',
            'subject_id' => $asset->id,
            'summary' => 'Dispose: '.$asset->name.' ('.$asset->tag.') by '.strtolower(Asset::DISPOSAL_METHODS[$validated['method']]),
            'value' => $asset->cost,
            'payload' => ['proposed_method' => $validated['method'], 'reason' => $validated['reason']],
        ], $asset);

        return $this->respond($request, $workflowRequest);
    }

    private function respond(Request $request, $workflowRequest, int $status = 200): JsonResponse
    {
        $summary = $this->presenter->summary($workflowRequest, $request->user());

        return response()->json(['message' => RequestMessages::raised($summary), 'request' => $summary], $status);
    }
}
