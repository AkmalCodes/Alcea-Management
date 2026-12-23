<?php

namespace Tests\Feature;

use App\Models\Inventory;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class DashboardAndDemoTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_runs_and_history_adds_up(): void
    {
        // Before: the seeder used "Dry" / "Added", which the tables refuse, and seeded users before roles.
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(17, Inventory::count());
        $this->assertDatabaseHas('users', ['email' => 'owner@alcea.test']);

        foreach (Inventory::with('actions')->get() as $item) {
            $this->assertEqualsWithDelta($item->quantity, $item->actions->sum('quantity_changed'), 0.001, $item->name);
        }
    }

    public function test_dashboard_data(): void
    {
        $this->seed(DatabaseSeeder::class);
        $user = User::where('email', 'owner@alcea.test')->first();

        $this->actingAs($user)->get('/dashboard')->assertOk()->assertSee('Aisyah Rahman');

        $response = $this->actingAs($user)->getJson('/dashboard/data')->assertOk();
        $response->assertJsonPath('totals.items', 17)
            ->assertJsonPath('totals.low_stock', 5)
            ->assertJsonPath('totals.expiring_soon', 2)
            ->assertJsonPath('categories.dry', 7)
            ->assertJsonPath('activity.meta.total', 10);

        // The item furthest below its reorder level comes first.
        $this->assertSame('Vanilla Syrup', $response->json('low_stock.0.name'));
    }

    public function test_dashboard_activity_keeps_deleted_item_names(): void
    {
        $this->seed(DatabaseSeeder::class);
        $user = User::where('email', 'owner@alcea.test')->first();
        $item = Inventory::where('name', 'Eggs')->first();

        $this->actingAs($user)->deleteJson("/inventory/{$item->id}")->assertOk();

        $this->actingAs($user)->getJson('/dashboard/data')
            ->assertJsonPath('activity.items.0.inventory.name', 'Eggs')
            ->assertJsonPath('activity.items.0.action_type', 'removed')
            ->assertJsonPath('totals.items', 16);
    }

    public function test_demo_build_writes_a_static_site(): void
    {
        $out = base_path('build/test-demo');

        $this->artisan('demo:build', ['--out' => 'build/test-demo', '--cname' => 'alcea.example.test'])->assertSuccessful();

        foreach (['index.html', 'dashboard/index.html', 'inventory/index.html', 'inventory/item/index.html', '404.html',
            'requests/index.html', 'requests/view/index.html', 'assets/index.html', 'assets/view/index.html',
            'js/core/workflow-core.js', 'js/demo-workflow.js', 'js/requests.js', 'js/assets.js',
            'css/alcea.css', 'js/app.js', 'js/demo-store.js', 'js/demo-data.js', 'img/logo.svg', 'CNAME', '.nojekyll'] as $file) {
            $this->assertFileExists("$out/$file");
        }

        $home = File::get("$out/index.html");
        $this->assertStringContainsString('"demo":true', $home);
        $this->assertStringNotContainsString('csrf-token', $home);
        $data = File::get("$out/js/demo-data.js");
        $this->assertStringContainsString('Arabica Beans', $data);
        $this->assertStringContainsString('Espresso Machine', $data);       // assets
        $this->assertStringContainsString('Used in service (month total)', $data); // 18 months of usage
        $this->assertStringContainsString('"forecast": {}', $data);       // no --forecast: none
        $this->assertSame("alcea.example.test\n", File::get("$out/CNAME"));

        File::deleteDirectory($out);
    }

    public function test_demo_build_refuses_unsafe_folders(): void
    {
        $this->artisan('demo:build', ['--out' => '../outside'])->assertFailed();
        $this->artisan('demo:build', ['--out' => 'public'])->assertFailed();
    }
}
