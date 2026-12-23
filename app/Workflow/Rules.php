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

    public static function qualifies(array $step, array $user, ?string $station): bool
    {
        return self::hasPermission($user, $step['permission'])
            && (empty($step['station']) || self::coversStation($user, $station));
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
}
