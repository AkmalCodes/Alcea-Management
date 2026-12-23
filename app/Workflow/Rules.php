<?php

namespace App\Workflow;

/**
 * Approval rules: the same logic as public/js/core/workflow-core.js (the demo's copy).
 * Both are run against tests/scenarios/workflow.json, so they cannot drift apart.
 *
 * A user here is ['id' => .., 'permissions' => [..], 'station' => ?string] (null station = every station);
 * a process is one entry of config/workflows.json -> processes.
 */
class Rules
{
    public static function hasPermission(array $user, string $permission): bool
    {
        return in_array($permission, $user['permissions'] ?? [], true);
    }

    public static function isOwner(array $user): bool
    {
        return self::hasPermission($user, 'roles.manage');
    }

    public static function coversStation(array $user, ?string $station): bool
    {
        return empty($user['station']) || $user['station'] === $station;
    }

    /**
     * Who a step is for. Seed steps only say `permission`; steps edited in workflow setup say
     * receiver: {type: permission, permission} or {type: user, user_id, fallback}.
     *
     * @return array{type: string, permission?: ?string, user_id?: int, fallback?: ?string}
     */
    public static function receiverOf(array $step): array
    {
        $receiver = $step['receiver'] ?? null;
        if (($receiver['type'] ?? null) === 'user') {
            return ['type' => 'user', 'user_id' => (int) $receiver['user_id'], 'fallback' => $receiver['fallback'] ?? null];
        }

        return ['type' => 'permission', 'permission' => $receiver['permission'] ?? $step['permission'] ?? null];
    }

    private static function holdsAtStation(array $step, array $user, ?string $permission, ?string $station): bool
    {
        return $permission !== null
            && self::hasPermission($user, $permission)
            && (empty($step['station']) || self::coversStation($user, $station));
    }

    /** May hold this step: the permission (at the station for station steps), or the named user / fallback holders. */
    public static function qualifies(array $step, array $user, ?string $station): bool
    {
        $receiver = self::receiverOf($step);
        if ($receiver['type'] === 'user') {
            return $user['id'] === $receiver['user_id'] || self::holdsAtStation($step, $user, $receiver['fallback'], $station);
        }

        return self::holdsAtStation($step, $user, $receiver['permission'], $station);
    }

    /** @return array<int, array> the steps this request goes through */
    public static function route(array $process, float $value, float $limit): array
    {
        return array_values(array_filter(
            $process['steps'],
            fn (array $step) => ($step['when'] ?? 'always') !== 'over_limit' || $value > $limit,
        ));
    }

    public static function autoReason(array $step, array $requester, ?string $station): ?string
    {
        if ($step['self'] === 'skip' && self::qualifies($step, $requester, $station)) {
            return "Requester's own authority";
        }
        if ($step['self'] === 'owner' && self::isOwner($requester)) {
            return "Owner's own request";
        }

        return null;
    }

    /** @return array{pending: int, auto: array<int, array{index: int, code: string, reason: string}>} pending -1 = all done */
    public static function nextPending(array $steps, int $fromIndex, array $requester, ?string $station): array
    {
        $auto = [];
        for ($index = $fromIndex; $index < count($steps); $index++) {
            $reason = self::autoReason($steps[$index], $requester, $station);
            if ($reason === null) {
                return ['pending' => $index, 'auto' => $auto];
            }
            $auto[] = ['index' => $index, 'code' => $steps[$index]['code'], 'reason' => $reason];
        }

        return ['pending' => -1, 'auto' => $auto];
    }

    public static function canAct(?array $step, array $user, ?array $requester, ?string $station): bool
    {
        if ($step === null || ! self::qualifies($step, $user, $station)) {
            return false;
        }
        if ($requester !== null && $user['id'] === $requester['id']) {
            return in_array($step['self'], ['allow', 'skip'], true);
        }

        return true;
    }

    /**
     * The users who get a task for the step, from the active users only (same as workflow-core.js).
     * Named user: just them when they may act, otherwise the fallback permission's holders. Sorted by id.
     *
     * @param  array<int, array>  $activeUsers
     * @return array<int, array>
     */
    public static function receivers(?array $step, array $activeUsers, ?array $requester, ?string $station): array
    {
        if ($step === null) {
            return [];
        }
        $receiver = self::receiverOf($step);
        if ($receiver['type'] === 'user') {
            foreach ($activeUsers as $user) {
                if ($user['id'] === $receiver['user_id'] && self::canAct($step, $user, $requester, $station)) {
                    return [$user];
                }
            }
            if (empty($receiver['fallback'])) {
                return [];
            }

            return self::receivers([...$step, 'receiver' => ['type' => 'permission', 'permission' => $receiver['fallback']]], $activeUsers, $requester, $station);
        }

        $list = array_values(array_filter($activeUsers, fn (array $user) => self::canAct($step, $user, $requester, $station)));
        usort($list, fn (array $a, array $b) => $a['id'] <=> $b['id']);

        return $list;
    }

    /** ISO time `days` whole days later, in the same format as the JS copy (2026-12-25T08:00:00.000Z). */
    public static function dueAt(string $fromIso, int $days): string
    {
        return (new \DateTimeImmutable($fromIso))->setTimezone(new \DateTimeZone('UTC'))
            ->modify("+{$days} days")->format('Y-m-d\TH:i:s.v\Z');
    }

    /** An open task whose due time has passed. Worked out when read: there is no background job. */
    public static function isOverdue(array $task, string $nowIso): bool
    {
        return ($task['status'] ?? null) === 'open'
            && ! empty($task['due_at'])
            && (new \DateTimeImmutable($task['due_at'])) < (new \DateTimeImmutable($nowIso));
    }
}
