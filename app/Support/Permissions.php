<?php

namespace App\Support;

/**
 * The fixed list of permissions and stations from config/workflows.json.
 * Roles are made of these; workflow steps check them (never role names).
 */
class Permissions
{
    /** @return array<string, string> permission code => label */
    public static function all(): array
    {
        return config('workflows.permissions', []);
    }

    public static function codes(): array
    {
        return array_keys(self::all());
    }

    /** @return array<string, string> station code => label */
    public static function stations(): array
    {
        return config('workflows.stations', []);
    }

    /** Only known codes, no duplicates, in the order of the list. */
    public static function clean(array $codes): array
    {
        return array_values(array_intersect(self::codes(), $codes));
    }
}
