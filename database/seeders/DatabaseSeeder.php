<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RolesTableSeeder::class,
            InventoryTableSeeder::class,
        ]);

        // One sample login per role (listed on the home page). Local sample accounts only.
        foreach (require __DIR__.'/data/team.php' as $member) {
            $user = User::updateOrCreate(
                ['email' => $member['email']],
                ['name' => $member['name'], 'password' => 'password'],
            );
            $user->forceFill([
                'role_id' => Role::where('slug', $member['role'])->value('id'),
                'station' => $member['station'],
            ])->save();
        }
    }
}
