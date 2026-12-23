<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use App\Models\WorkflowRequest;
use App\Models\WorkflowTask;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\SampleWorkflowSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The sample story replays cleanly and ends where data/story.php says (the demo is checked against the same list). */
class SampleStoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_story_replays_and_every_request_ends_where_expected(): void
    {
        $this->seed(DatabaseSeeder::class);
        $seeder = new SampleWorkflowSeeder;
        $seeder->run();
        $story = require database_path('seeders/data/story.php');

        $ids = $seeder->requestIds();
        $this->assertCount(count($story['expect']), $ids);
        foreach ($story['expect'] as $key => [$status, $step]) {
            $request = WorkflowRequest::findOrFail($ids[$key]);
            $this->assertSame([$status, $step], [$request->status, $request->current_step], $key);
        }

        // Times are in the past and in story order.
        $this->assertTrue(WorkflowRequest::where('created_at', '>', now())->doesntExist());
        $this->assertTrue(WorkflowRequest::findOrFail($ids['milk_in'])->created_at->lt(now()->subDays(19)));

        // Open tasks per person, overdue ones included (printed by the demo check too).
        $open = WorkflowTask::open()->get()->groupBy('user_id')->map->count();
        $overdue = WorkflowTask::open()->where('due_at', '<', now())->get()->groupBy('user_id')->map->count();
        foreach ($story['open_tasks'] as $email => $expected) {
            $id = User::where('email', $email)->value('id');
            $this->assertSame($expected, [$open[$id] ?? 0, $overdue[$id] ?? 0], $email);
        }
        $this->assertGreaterThan(0, $overdue->sum());
        $this->assertGreaterThan(30, AuditLog::count());

        // Every role's dashboard now has something in it.
        $manager = $this->actingAs(User::where('email', 'manager@alcea.test')->first())->getJson('/dashboard/data')->assertOk();
        $this->assertNotEmpty($manager->json('tasks.items'));
        $this->assertGreaterThan(0, $manager->json('team.counts.pending'));
        $inspector = $this->actingAs(User::where('email', 'inspector@alcea.test')->first())->getJson('/dashboard/data');
        $this->assertNotEmpty($inspector->json('assets.waiting'));
        $this->assertNotEmpty($inspector->json('assets.recent'));
        $owner = $this->actingAs(User::where('email', 'owner@alcea.test')->first())->getJson('/dashboard/data');
        $this->assertNotEmpty($owner->json('owner.slowest'));
        $this->assertNotEmpty($owner->json('team.overdue_tasks'));
        $this->assertGreaterThan(0, collect($owner->json('owner.per_process'))->sum('count'));
    }
}
