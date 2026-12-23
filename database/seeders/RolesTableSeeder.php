<?php

namespace Database\Seeders;

use App\Models\Role;
use Illuminate\Database\Seeder;

/**
 * The starting roles from config/workflows.json. Ids are fixed (users.role_id defaults to 2 =
 * Employee), and running it again only refreshes labels and permissions.
 */
class RolesTableSeeder extends Seeder
{
    private const IDS = ['employer' => 1, 'employee' => 2, 'manager' => 3, 'inspector' => 4];

    public function run(): void
    {
        foreach (config('workflows.roles') as $slug => $role) {
            $record = Role::firstOrNew(['slug' => $slug]);
            if (! $record->exists && isset(self::IDS[$slug])) {
                $record->id = self::IDS[$slug];
            }
            $record->fill([
                'role_name' => $role['label'],
                'description' => $role['description'],
                // The Employer's list is never stored: Role::permissionCodes() always returns every permission.
                'permissions' => $role['permissions'] === '*' ? [] : $role['permissions'],
                'is_system' => $role['system'],
            ])->save();
        }
    }
}
