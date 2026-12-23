<?php

namespace App\Support;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Writes the transaction log. Every change in the app calls Audit::record() next to the change,
 * inside the same transaction where there is one, so a rolled-back change leaves no log line.
 *
 *   Audit::record('stock.moved', 'Milk +12 (stock in)', subject: $item, after: [...]);
 */
class Audit
{
    /** @param  array<string, mixed>|null  $before  @param  array<string, mixed>|null  $after */
    public static function record(
        string $event,
        string $summary,
        ?Model $subject = null,
        ?array $before = null,
        ?array $after = null,
        ?string $reference = null,
        ?string $station = null,
        ?User $by = null,
    ): AuditLog {
        $by ??= auth()->user();

        return AuditLog::create([
            'occurred_at' => now(),
            'user_id' => $by?->id,
            'user_name' => $by?->name,
            'role_name' => $by?->role?->role_name,
            'event' => $event,
            'group' => explode('.', $event)[0],
            'subject_type' => $subject ? class_basename($subject) : null,
            'subject_id' => $subject?->getKey(),
            'reference' => $reference,
            'station' => $station,
            'summary' => mb_substr($summary, 0, 255),
            'before' => $before,
            'after' => $after,
            'ip' => app()->runningInConsole() ? null : request()->ip(),
        ]);
    }

    /** Only the keys that changed, as [before, after]; nothing when nothing changed. */
    public static function diff(array $before, array $after): array
    {
        $changedBefore = [];
        $changedAfter = [];
        foreach (array_unique([...array_keys($before), ...array_keys($after)]) as $key) {
            if (($before[$key] ?? null) != ($after[$key] ?? null)) {
                $changedBefore[$key] = $before[$key] ?? null;
                $changedAfter[$key] = $after[$key] ?? null;
            }
        }

        return [$changedBefore, $changedAfter];
    }
}
