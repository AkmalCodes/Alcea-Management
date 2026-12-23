<?php

namespace Tests\Feature;

use App\Models\Inventory;
use App\Models\User;
use App\Models\WorkflowRequest;
use App\Models\WorkflowTask;
use App\Models\WorkflowVersion;
use App\Workflow\Definitions;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Workflow tasks: every receiver of a step gets a task, the first to act wins and the
 * other tasks close, returns give the requester a task, and requests keep their version.
 */
class WorkflowTasksTest extends TestCase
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

    /** Fresh Milk: bar station, RM7.50 a liter. */
    private function raiseStockIn(int $change, string $email = 'barista@alcea.test'): int
    {
        $milk = Inventory::where('name', 'Fresh Milk')->firstOrFail();

        return $this->actingAs($this->member($email))
            ->postJson("/inventory/{$milk->id}/adjust", ['change' => $change, 'reason' => 'Delivery'])
            ->assertOk()->json('request.id');
    }

    /** @return array<string, string> receiver name => task status, for one step */
    private function tasksOf(int $requestId, ?string $step): array
    {
        return WorkflowTask::with('user')->where('workflow_request_id', $requestId)->where('step', $step)->get()
            ->mapWithKeys(fn (WorkflowTask $task) => [$task->user->name => $task->status])->all();
    }

    public function test_raising_gives_every_receiver_a_task_with_a_due_date(): void
    {
        $id = $this->raiseStockIn(4);

        $this->assertSame(['Aisyah Rahman' => 'open', 'Daniel Lee' => 'open'], $this->tasksOf($id, 'verify'));
        $task = WorkflowTask::where('workflow_request_id', $id)->first();
        $this->assertEqualsWithDelta(now()->addDays(2)->timestamp, $task->due_at->timestamp, 5);
    }

    public function test_first_to_act_completes_the_step_and_the_other_tasks_close(): void
    {
        $id = $this->raiseStockIn(20); // RM150: verify, then the owner approves

        $this->actingAs($this->member('manager@alcea.test'))->postJson("/requests/$id/act", ['decision' => 'approve'])->assertOk();

        $this->assertSame(['Aisyah Rahman' => 'closed', 'Daniel Lee' => 'done'], $this->tasksOf($id, 'verify'));
        $closed = WorkflowTask::where('workflow_request_id', $id)->where('status', 'closed')->first();
        $this->assertSame('Done by Daniel Lee', $closed->closed_reason);
        $this->assertSame(['Aisyah Rahman' => 'open'], $this->tasksOf($id, 'approve'));

        $this->actingAs($this->member('owner@alcea.test'))->postJson("/requests/$id/act", ['decision' => 'approve'])->assertOk();
        $this->assertSame(0, WorkflowTask::where('workflow_request_id', $id)->open()->count());
        $this->assertSame('approved', WorkflowRequest::find($id)->status);
    }

    public function test_only_a_task_holder_may_act(): void
    {
        $owner = $this->member('owner@alcea.test');
        $owner->forceFill(['active' => false])->save();
        $id = $this->raiseStockIn(4);
        $owner->forceFill(['active' => true])->save();

        // The owner holds the permission but was inactive when the task was given out.
        $this->assertSame(['Daniel Lee' => 'open'], $this->tasksOf($id, 'verify'));
        $this->actingAs($owner)->postJson("/requests/$id/act", ['decision' => 'approve'])->assertForbidden();
        $this->actingAs($this->member('manager@alcea.test'))->postJson("/requests/$id/act", ['decision' => 'approve'])->assertOk();
    }

    public function test_return_gives_the_requester_a_task_and_resubmit_starts_again(): void
    {
        $id = $this->raiseStockIn(4);
        $this->actingAs($this->member('manager@alcea.test'))
            ->postJson("/requests/$id/act", ['decision' => 'return', 'remark' => 'Wrong amount'])->assertOk();

        $this->assertSame(['Aisyah Rahman' => 'closed', 'Daniel Lee' => 'done'], $this->tasksOf($id, 'verify'));
        $this->assertSame(['Aina Zulkifli' => 'open'], $this->tasksOf($id, null));

        $this->actingAs($this->member('barista@alcea.test'))
            ->postJson("/requests/$id/resubmit", ['remark' => 'Fixed', 'amount' => 3])->assertOk();

        $this->assertSame(['Aina Zulkifli' => 'done'], $this->tasksOf($id, null));
        $this->assertSame(2, WorkflowTask::where('workflow_request_id', $id)->where('step', 'verify')->open()->count());
    }

    public function test_reject_and_cancel_close_every_open_task(): void
    {
        $rejected = $this->raiseStockIn(4);
        $this->actingAs($this->member('manager@alcea.test'))
            ->postJson("/requests/$rejected/act", ['decision' => 'reject', 'remark' => 'Not needed'])->assertOk();
        $this->assertSame(0, WorkflowTask::where('workflow_request_id', $rejected)->open()->count());
        $this->assertSame('Rejected by Daniel Lee', WorkflowTask::where('workflow_request_id', $rejected)->where('status', 'closed')->value('closed_reason'));

        $cancelled = $this->raiseStockIn(4);
        $this->actingAs($this->member('barista@alcea.test'))->postJson("/requests/$cancelled/cancel")->assertOk();
        $this->assertSame(0, WorkflowTask::where('workflow_request_id', $cancelled)->open()->count());
        $this->assertSame('Cancelled by the requester', WorkflowTask::where('workflow_request_id', $cancelled)->value('closed_reason'));
    }

    public function test_no_receiver_leaves_the_request_waiting_with_no_tasks(): void
    {
        User::whereIn('email', ['owner@alcea.test', 'manager@alcea.test'])->update(['active' => false]);
        $id = $this->raiseStockIn(4);

        $request = WorkflowRequest::find($id);
        $this->assertSame('pending', $request->status);
        $this->assertSame('verify', $request->current_step);
        $this->assertSame(0, WorkflowTask::where('workflow_request_id', $id)->count());
    }

    public function test_requests_keep_the_version_they_were_raised_on(): void
    {
        $first = $this->raiseStockIn(4);
        $v1 = Definitions::published('stock_in');
        $this->assertSame($v1->id, WorkflowRequest::find($first)->workflow_version_id);

        // Version 2: a single approve step for the owner, no verify.
        $v1->update(['status' => WorkflowVersion::RETIRED]);
        $v2 = WorkflowVersion::create([
            'process' => 'stock_in', 'version' => 2, 'status' => WorkflowVersion::PUBLISHED, 'published_at' => now(),
            'steps' => [['code' => 'approve', 'label' => 'Approve', 'receiver' => ['type' => 'permission', 'permission' => 'stock.approve'], 'station' => false, 'when' => 'always', 'self' => 'owner']],
        ]);

        // The first request still waits for verify (version 1) and the manager may still act on it.
        $this->assertSame('verify', WorkflowRequest::find($first)->current_step);
        $this->actingAs($this->member('manager@alcea.test'))->postJson("/requests/$first/act", ['decision' => 'approve'])->assertOk();

        $second = $this->raiseStockIn(4);
        $this->assertSame($v2->id, WorkflowRequest::find($second)->workflow_version_id);
        $this->assertSame(['Aisyah Rahman' => 'open'], $this->tasksOf($second, 'approve'));
    }

    public function test_screens_get_tasks_due_dates_and_the_no_receiver_flag(): void
    {
        $id = $this->raiseStockIn(4);
        $manager = $this->member('manager@alcea.test');

        $this->actingAs($manager)->getJson("/requests/$id/data")
            ->assertJsonPath('request.can_act', true)
            ->assertJsonPath('request.no_receiver', false)
            ->assertJsonPath('request.my_task.status', 'open')
            ->assertJsonPath('request.my_task.overdue', false)
            ->assertJsonCount(2, 'request.tasks')
            ->assertJsonPath('request.tasks.0.step_label', 'Verify');

        // Past due: shown as overdue in the request, the waiting list and the dashboard.
        WorkflowTask::where('workflow_request_id', $id)->update(['due_at' => now()->subDay()]);
        $this->actingAs($manager)->getJson("/requests/$id/data")->assertJsonPath('request.my_task.overdue', true);
        $this->actingAs($manager)->getJson('/requests/list?tab=tasks')->assertJsonPath('meta.total', 1)->assertJsonPath('counts.tasks', 1);
        $this->actingAs($manager)->getJson('/dashboard/data')->assertJsonPath('tasks.total', 1)->assertJsonPath('tasks.overdue', 1);

        // Nobody can receive it: flagged for the Employer.
        User::whereIn('email', ['owner@alcea.test', 'manager@alcea.test'])->update(['active' => false]);
        $lonely = $this->raiseStockIn(4);
        User::where('email', 'owner@alcea.test')->update(['active' => true]);
        $this->actingAs($this->member('owner@alcea.test'))->getJson("/requests/$lonely/data")
            ->assertJsonPath('request.no_receiver', true)
            ->assertJsonPath('request.waiting_for', []);
    }
}
