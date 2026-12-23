<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\LogController;
use App\Models\AuditLog;
use App\Models\Inventory;
use App\Models\User;
use App\Models\WorkflowTask;
use App\Support\Audit;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

/**
 * The team tree (reports to), deactivating people, and the transaction log: what is written,
 * who may read which lines, and the CSV.
 */
class OrganisationAndLogTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = $this->member('owner@alcea.test');
    }

    private function member(string $email): User
    {
        return User::where('email', $email)->firstOrFail();
    }

    private function raiseStockIn(string $email, int $change = 2): int
    {
        $milk = Inventory::where('name', 'Fresh Milk')->firstOrFail();

        return $this->actingAs($this->member($email))
            ->postJson("/inventory/{$milk->id}/adjust", ['change' => $change, 'reason' => 'Delivery'])->assertOk()->json('request.id');
    }

    public function test_seeded_team_tree_and_reports_to_rules(): void
    {
        $daniel = $this->member('manager@alcea.test');
        $aina = $this->member('barista@alcea.test');
        $this->assertSame($daniel->id, $aina->reports_to);
        $this->assertEqualsCanonicalizing([$aina->id], $daniel->teamIds());
        $this->assertCount(5, $this->owner->teamIds());

        // No reporting to yourself, and no loops.
        $this->actingAs($this->owner)->patchJson("/admin/users/{$daniel->id}", ['reports_to' => $daniel->id])
            ->assertUnprocessable()->assertJsonPath('message', 'Daniel Lee cannot report to themselves.');
        $this->actingAs($this->owner)->patchJson("/admin/users/{$daniel->id}", ['reports_to' => $aina->id])
            ->assertUnprocessable()->assertJsonPath('message', 'Daniel Lee cannot report to someone who reports to them.');

        // Ravi moves under Daniel: logged, and the snapshot shows it.
        $ravi = $this->member('chef@alcea.test');
        $this->actingAs($this->owner)->patchJson("/admin/users/{$ravi->id}", ['reports_to' => $daniel->id])
            ->assertOk()->assertJsonPath('message', 'Ravi Kumar now reports to Daniel Lee.');
        $log = AuditLog::where('event', 'user.reports_to')->firstOrFail();
        $this->assertSame(['reports_to' => 'Mei Ling'], $log->before);
        $this->assertSame(['reports_to' => 'Daniel Lee'], $log->after);
        $this->assertEqualsCanonicalizing([$aina->id, $ravi->id], $daniel->fresh()->teamIds());
    }

    public function test_deactivating_hands_tasks_over_and_blocks_sign_in(): void
    {
        $daniel = $this->member('manager@alcea.test');
        $requestId = $this->raiseStockIn('barista@alcea.test');
        // Verify at the bar: Daniel and the owner hold tasks.
        $this->assertSame(2, WorkflowTask::where('workflow_request_id', $requestId)->open()->count());

        $this->actingAs($this->owner)->patchJson("/admin/users/{$this->owner->id}", ['active' => false])
            ->assertUnprocessable()->assertJsonPath('message', 'You cannot deactivate yourself.');

        $this->actingAs($this->owner)->patchJson("/admin/users/{$daniel->id}", ['active' => false])->assertOk();
        $this->assertFalse($daniel->fresh()->active);
        $this->assertDatabaseHas('workflow_tasks', ['workflow_request_id' => $requestId, 'user_id' => $daniel->id, 'status' => 'closed', 'closed_reason' => 'Daniel Lee was deactivated']);
        $this->assertDatabaseHas('audit_logs', ['event' => 'user.deactivated', 'subject_id' => $daniel->id]);

        // Signed out on the next click; cannot sign in again, with a clear message.
        $this->actingAs($daniel->fresh())->getJson('/dashboard/data')->assertUnauthorized();
        $this->postJson('/login', ['email' => 'manager@alcea.test', 'password' => 'password'])
            ->assertUnprocessable()->assertJsonPath('errors.email.0', 'This account has been deactivated. Ask the owner to turn it back on.');

        $this->actingAs($this->owner)->patchJson("/admin/users/{$daniel->id}", ['active' => true])->assertOk();
        $this->assertDatabaseHas('audit_logs', ['event' => 'user.activated', 'subject_id' => $daniel->id]);
    }

    public function test_last_receiver_leaving_gives_the_step_to_new_receivers(): void
    {
        // Bar Verify step: Daniel and the owner hold it. A deputy Employer (who joins after the tasks
        // were given) deactivates both; the step must not be left with nobody.
        $requestId = $this->raiseStockIn('barista@alcea.test');
        $deputy = User::factory()->create(['name' => 'Deputy', 'role_id' => $this->owner->role_id, 'station' => null]);
        $this->actingAs($deputy)->patchJson("/admin/users/{$this->owner->id}", ['active' => false])->assertOk();
        $daniel = $this->member('manager@alcea.test');
        $this->actingAs($deputy)->patchJson("/admin/users/{$daniel->id}", ['active' => false])->assertOk();

        // Both original receivers gone: the step went to the deputy (the only active holder left).
        $open = WorkflowTask::with('user')->where('workflow_request_id', $requestId)->open()->get();
        $this->assertSame(['Deputy'], $open->pluck('user.name')->all());
    }

    public function test_everything_is_logged_through_a_request(): void
    {
        $this->postJson('/login', ['email' => 'nobody@alcea.test', 'password' => 'nope'])->assertUnprocessable();
        $this->postJson('/login', ['email' => 'barista@alcea.test', 'password' => 'password'])->assertOk();
        $requestId = $this->raiseStockIn('barista@alcea.test');
        $this->actingAs($this->member('manager@alcea.test'))->postJson("/requests/$requestId/act", ['decision' => 'approve'])->assertOk();

        $events = AuditLog::orderBy('id')->pluck('event')->all();
        foreach (['auth.login', 'auth.login_failed', 'workflow.raised', 'task.assigned', 'workflow.approved', 'task.done', 'task.closed', 'stock.moved', 'workflow.applied'] as $event) {
            $this->assertContains($event, $events);
        }
        $moved = AuditLog::where('event', 'stock.moved')->firstOrFail();
        $this->assertSame('bar', $moved->station);
        $this->assertNotNull($moved->reference);
        $this->assertEquals($moved->before['quantity'] + 2, $moved->after['quantity']);
    }

    public function test_log_scope_follows_the_team_tree(): void
    {
        $this->raiseStockIn('barista@alcea.test');   // Aina (reports to Daniel)
        $this->raiseStockIn('chef@alcea.test', 1);   // Ravi (reports to Mei Ling); Fresh Milk is a bar item but anyone may raise
        $aina = $this->member('barista@alcea.test');
        $ravi = $this->member('chef@alcea.test');

        $daniel = $this->actingAs($this->member('manager@alcea.test'))->getJson('/admin/logs/data?group=workflow')->assertOk()->assertJsonPath('scope', 'team');
        $people = collect($daniel->json('items'))->pluck('user_id')->unique()->all();
        $this->assertContains($aina->id, $people);
        $this->assertNotContains($ravi->id, $people);
        // Asking for someone outside the team gives nothing.
        $this->actingAs($this->member('manager@alcea.test'))->getJson("/admin/logs/data?user_id={$ravi->id}")->assertJsonPath('meta.total', 0);

        $owner = $this->actingAs($this->owner)->getJson('/admin/logs/data?group=workflow')->assertJsonPath('scope', 'everyone');
        $this->assertContains($ravi->id, collect($owner->json('items'))->pluck('user_id')->all());

        // Employees cannot open the log at all.
        $this->actingAs($aina)->getJson('/admin/logs/data')->assertForbidden();
        $this->actingAs($aina)->get('/admin/logs')->assertForbidden();
    }

    public function test_filters_csv_and_append_only(): void
    {
        $this->raiseStockIn('barista@alcea.test');
        $ref = AuditLog::where('event', 'workflow.raised')->value('reference');
        $this->actingAs($this->owner)->getJson('/admin/logs/data?search='.urlencode($ref))->assertOk()
            ->assertJsonPath('items.0.reference', $ref);
        $this->actingAs($this->owner)->getJson('/admin/logs/data?group=nope')->assertUnprocessable();

        Audit::record('item.updated', '=HYPERLINK("http://x") sneaky', by: $this->owner);
        $csv = $this->actingAs($this->owner)->get('/admin/logs/export')->assertOk()->streamedContent();
        $this->assertStringStartsWith('When,Who,Role,Event,Reference,Station,Summary,Before,After', $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertSame("'-1", LogController::safeCell('-1'));

        $this->expectException(LogicException::class);
        AuditLog::first()->update(['summary' => 'changed']);
    }

    public function test_role_changes_are_logged(): void
    {
        $this->actingAs($this->owner)->postJson('/admin/roles', ['name' => 'Supervisor', 'permissions' => ['stock.verify']])->assertCreated();
        $role = \App\Models\Role::where('role_name', 'Supervisor')->firstOrFail();
        $this->actingAs($this->owner)->patchJson("/admin/roles/{$role->id}", ['name' => 'Supervisor', 'permissions' => ['stock.verify', 'logs.view']])->assertOk();
        $updated = AuditLog::where('event', 'role.updated')->firstOrFail();
        $this->assertSame(['permissions' => ['stock.verify']], $updated->before);
        $this->assertSame(['permissions' => ['stock.verify', 'logs.view']], $updated->after);
        $this->actingAs($this->owner)->deleteJson("/admin/roles/{$role->id}")->assertOk();
        $this->assertSame(['role.created', 'role.updated', 'role.deleted'], AuditLog::where('group', 'role')->orderBy('id')->pluck('event')->all());
    }
}
