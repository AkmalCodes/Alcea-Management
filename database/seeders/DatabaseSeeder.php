<?php

namespace Database\Seeders;

use App\Models\Asset;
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

        // Second pass: everyone exists now, so "reports to" can point at them.
        foreach (require __DIR__.'/data/team.php' as $member) {
            User::where('email', $member['email'])->update([
                'reports_to' => $member['reports_to'] ? User::where('email', $member['reports_to'])->value('id') : null,
            ]);
        }

        foreach (require __DIR__.'/data/assets.php' as $row) {
            $months = $row['bought_months_ago'];
            unset($row['bought_months_ago']);
            Asset::updateOrCreate(['tag' => $row['tag']], [...$row, 'purchase_date' => now()->subMonthsNoOverflow($months)->toDateString()]);
        }

        // Sample requests, tasks and log history (data/story.php). Tests start from an empty history instead.
        if (! app()->runningUnitTests()) {
            $this->call(SampleWorkflowSeeder::class);
        }
    }
}
