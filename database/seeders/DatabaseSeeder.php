<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     * Roles go first: every user row points at a role (role_id defaults to 2, "employee").
     */
    public function run(): void
    {
        $this->call([
            RolesTableSeeder::class,
            InventoryTableSeeder::class,
        ]);

        // Demo login shown on the home page. Local sample account only.
        User::updateOrCreate(
            ['email' => 'demo@alcea.test'],
            ['name' => 'Demo Barista', 'password' => 'password', 'role_id' => 1],
        );
    }
}
