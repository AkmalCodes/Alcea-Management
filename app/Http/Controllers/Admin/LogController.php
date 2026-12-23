<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\Permissions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Transaction log ("logs.view"). Whoever manages roles sees every line; everyone else sees their own
 * lines and those of the people below them in the reports-to tree. Read-only: no edit, no delete.
 */
class LogController extends Controller
{
    public const PER_PAGE = 25;

    public const GROUPS = [
        'workflow' => 'Requests',
        'task' => 'Tasks',
        'stock' => 'Stock',
        'item' => 'Items',
        'asset' => 'Assets',
        'role' => 'Roles',
        'user' => 'Team',
        'workflow_setup' => 'Workflow setup',
        'setting' => 'Settings',
        'auth' => 'Sign-ins',
    ];

    public function view(): View
    {
        return view('admin.logs');
    }

    public function data(Request $request): JsonResponse
    {
        $page = $this->query($request)->paginate(self::PER_PAGE);
        $visible = $request->user()->visibleUserIds();

        return response()->json([
            'items' => collect($page->items())->map(fn (AuditLog $log) => $this->present($log)),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(),
                'total' => $page->total(), 'from' => $page->firstItem(), 'to' => $page->lastItem()],
            'filters' => [
                'users' => User::when($visible !== null, fn ($query) => $query->whereIn('id', $visible))->orderBy('name')->get(['id', 'name'])
                    ->map(fn (User $user) => ['id' => $user->id, 'name' => $user->name]),
                'groups' => collect(self::GROUPS)->map(fn ($label, $code) => ['code' => $code, 'label' => $label])->values(),
                'stations' => collect(Permissions::stations())->map(fn ($label, $code) => ['code' => $code, 'label' => $label])->values(),
            ],
            'scope' => $visible === null ? 'everyone' : 'team',
        ]);
    }

    /** The filtered lines as CSV (every page, newest first), for a spreadsheet. */
    public function export(Request $request): StreamedResponse
    {
        $query = $this->query($request);
        $name = 'alcea_transaction_log_'.now()->format('Ymd_His').'.csv';

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['When', 'Who', 'Role', 'Event', 'Reference', 'Station', 'Summary', 'Before', 'After']);
            $query->chunk(500, function ($logs) use ($out) {
                foreach ($logs as $log) {
                    fputcsv($out, array_map([self::class, 'safeCell'], [
                        $log->occurred_at->toIso8601String(), $log->user_name, $log->role_name, $log->event, $log->reference,
                        $log->station, $log->summary,
                        $log->before ? json_encode($log->before, JSON_UNESCAPED_UNICODE) : '',
                        $log->after ? json_encode($log->after, JSON_UNESCAPED_UNICODE) : '',
                    ]));
                }
            });
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Spreadsheets run cells that start with = + - @ as formulas; a leading quote keeps them as text. */
    public static function safeCell(mixed $value): string
    {
        $text = (string) ($value ?? '');

        return preg_match('/^[=+\-@\t\r]/', $text) ? "'".$text : $text;
    }

    // ------------------------------------------------------------------

    private function query(Request $request): Builder
    {
        $filters = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'user_id' => ['nullable', 'integer'],
            'group' => ['nullable', 'string', 'in:'.implode(',', array_keys(self::GROUPS))],
            'station' => ['nullable', 'string', 'max:20'],
            'search' => ['nullable', 'string', 'max:100'],
        ]);
        $visible = $request->user()->visibleUserIds();

        return AuditLog::query()
            ->when($visible !== null, fn (Builder $query) => $query->whereIn('user_id', $visible))
            ->when($filters['from'] ?? null, fn (Builder $query, $from) => $query->where('occurred_at', '>=', $from.' 00:00:00'))
            ->when($filters['to'] ?? null, fn (Builder $query, $to) => $query->where('occurred_at', '<=', $to.' 23:59:59'))
            ->when($filters['user_id'] ?? null, fn (Builder $query, $userId) => $query->where('user_id', $userId))
            ->when($filters['group'] ?? null, fn (Builder $query, $group) => $query->where('group', $group))
            ->when($filters['station'] ?? null, fn (Builder $query, $station) => $query->where('station', $station))
            ->when($filters['search'] ?? null, function (Builder $query, $search) {
                $like = '%'.$search.'%';
                $query->where(fn (Builder $inner) => $inner->where('reference', 'like', $like)->orWhere('summary', 'like', $like));
            })
            ->orderByDesc('occurred_at')->orderByDesc('id');
    }

    private function present(AuditLog $log): array
    {
        return [
            'id' => $log->id,
            'occurred_at' => $log->occurred_at->toIso8601String(),
            'user_id' => $log->user_id,
            'user_name' => $log->user_name,
            'role_name' => $log->role_name,
            'event' => $log->event,
            'group' => $log->group,
            'group_label' => self::GROUPS[$log->group] ?? $log->group,
            'subject_type' => $log->subject_type,
            'subject_id' => $log->subject_id,
            'reference' => $log->reference,
            'station' => $log->station,
            'summary' => $log->summary,
            'before' => $log->before,
            'after' => $log->after,
        ];
    }
}
