<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\Inventory;
use App\Models\User;
use App\Models\WorkflowTask;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Each role gets its own dashboard cards, and the Tasks inbox lists the user's tasks by tab. */
class RoleDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function member(string $email): User
    {
        return User::where('email', $email)->firstOrFail();
    }

    private function cards(string $email): array
    {
        return $this->actingAs($this->member($email))->getJson('/dashboard/data')->assertOk()->json('cards');
    }

    public function test_cards_follow_permissions_and_the_team_tree(): void
    {
        $this->assertSame(['quick_links', 'tasks', 'my_requests', 'stock'], $this->cards('barista@alcea.test'));
        $this->assertSame(['quick_links', 'tasks', 'my_requests', 'stock', 'team', 'logs'], $this->cards('manager@alcea.test'));
        $this->assertSame(['quick_links', 'tasks', 'assets'], $this->cards('inspector@alcea.test'));
        $this->assertSame(['quick_links', 'tasks', 'my_requests', 'stock', 'team', 'assets', 'logs', 'owner'], $this->cards('owner@alcea.test'));

        // Cards a role does not get are not sent either.
        $inspector = $this->actingAs($this->member('inspector@alcea.test'))->getJson('/dashboard/data');
        $inspector->assertJsonMissingPath('totals')->assertJsonMissingPath('owner')->assertJsonMissingPath('logs')->assertJsonStructure(['assets' => ['waiting', 'recent']]);
    }

    public function test_station_users_see_their_station_stock(): void
    {
        $bar = $this->actingAs($this->member('barista@alcea.test'))->getJson('/dashboard/data')->json('low_stock');
        $this->assertNotEmpty(Inventory::lowStock()->where('station', '!=', 'bar')->get(), 'the sample data has low stock outside the bar');
        foreach ($bar as $item) {
            $this->assertSame('bar', $item['station']);
        }
        $all = $this->actingAs($this->member('owner@alcea.test'))->getJson('/dashboard/data')->json('low_stock');
        $this->assertCount(Inventory::lowStock()->count(), $all);
    }

    public function test_team_owner_and_inspector_cards_have_their_data(): void
    {
        $milk = Inventory::where('name', 'Fresh Milk')->firstOrFail();
        $requestId = $this->actingAs($this->member('barista@alcea.test'))->postJson("/inventory/{$milk->id}/adjust", ['change' => 2])->json('request.id');
        WorkflowTask::where('workflow_request_id', $requestId)->update(['due_at' => now()->subDay(), 'created_at' => now()->subDays(3)]);

        $team = $this->actingAs($this->member('owner@alcea.test'))->getJson('/dashboard/data')->json('team');
        $this->assertSame(5, $team['people']);
        $this->assertSame(1, $team['counts']['pending']);
        $this->assertNotEmpty($team['overdue_tasks']);
        $this->assertSame('Daniel Lee', $team['overdue_tasks'][0]['user_name']);

        $owner = $this->actingAs($this->member('owner@alcea.test'))->getJson('/dashboard/data')->json('owner');
        $this->assertSame(1, collect($owner['per_process'])->firstWhere('code', 'stock_in')['count']);
        $this->assertSame(3, collect($owner['slowest'])->firstWhere('user_name', 'Daniel Lee')['oldest_days']);
        $this->assertSame([], $owner['no_receiver']);

        // A disposal waits for the inspector, who sees the asset on their dashboard.
        $asset = Asset::where('status', 'active')->firstOrFail();
        $this->actingAs($this->member('owner@alcea.test'))->postJson("/assets/{$asset->id}/dispose", ['reason' => 'Broken beyond repair', 'method' => 'scrap'])->assertSuccessful();
        $assets = $this->actingAs($this->member('inspector@alcea.test'))->getJson('/dashboard/data')->json('assets');
        $this->assertSame($asset->id, $assets['waiting'][0]['id']);
    }

    public function test_menu_badge_counts_open_tasks_and_the_menu_groups_manage_pages(): void
    {
        $milk = Inventory::where('name', 'Fresh Milk')->firstOrFail();
        $this->actingAs($this->member('barista@alcea.test'))->postJson("/inventory/{$milk->id}/adjust", ['change' => 2]);
        $this->actingAs($this->member('manager@alcea.test'))->getJson('/requests/counts')->assertJsonPath('open_tasks', 1);
        $this->actingAs($this->member('barista@alcea.test'))->getJson('/requests/counts')->assertJsonPath('open_tasks', 0);

        $page = $this->actingAs($this->member('owner@alcea.test'))->get('/dashboard')->assertOk();
        $page->assertSee('Alcea <span class="brand-sub">Management</span>', false)
            ->assertSee('data-permission-any="logs.view workflow.manage roles.manage"', false)
            ->assertSee('data-theme-toggle', false)
            ->assertSee('id="page-scripts"', false)
            ->assertDontSee('>Reorder list</a>', false);
    }

    public function test_tasks_inbox_tabs(): void
    {
        $milk = Inventory::where('name', 'Fresh Milk')->firstOrFail();
        $first = $this->actingAs($this->member('barista@alcea.test'))->postJson("/inventory/{$milk->id}/adjust", ['change' => 2])->json('request.id');
        $this->actingAs($this->member('barista@alcea.test'))->postJson("/inventory/{$milk->id}/adjust", ['change' => 1]);
        WorkflowTask::where('workflow_request_id', $first)->update(['due_at' => now()->subHour()]);

        $daniel = $this->member('manager@alcea.test');
        $this->actingAs($daniel)->getJson('/tasks/data')->assertOk()
            ->assertJsonPath('counts.open', 2)->assertJsonPath('counts.overdue', 1)->assertJsonPath('counts.done', 0)
            ->assertJsonPath('items.0.request.id', $first)->assertJsonPath('items.0.overdue', true)->assertJsonPath('items.0.step_label', 'Verify');

        $this->actingAs($daniel)->postJson("/requests/$first/act", ['decision' => 'approve'])->assertOk();
        $this->actingAs($daniel)->getJson('/tasks/data?tab=done')->assertJsonPath('items.0.status', 'done')->assertJsonPath('counts.open', 1);
        // The owner's task on the same step closed when Daniel acted.
        $this->actingAs($this->member('owner@alcea.test'))->getJson('/tasks/data?tab=done')->assertJsonPath('items.0.status', 'closed')
            ->assertJsonPath('items.0.closed_reason', 'Done by Daniel Lee');
        $this->actingAs($daniel)->getJson('/tasks/data?tab=nope')->assertUnprocessable();
        $this->actingAs($daniel)->get('/tasks')->assertOk()->assertSee('My tasks');
    }
}
