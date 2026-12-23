<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Inventory;
use App\Models\User;
use App\Models\WorkflowRequest;
use App\Models\WorkflowVersion;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Workflow setup: drafts, publishing a new version, rollback by copying, checks on save,
 * and who may open the screen.
 */
class WorkflowSetupTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'owner@alcea.test')->firstOrFail();
    }

    private function member(string $email): User
    {
        return User::where('email', $email)->firstOrFail();
    }

    /** The live stock-in steps with one change applied. */
    private function stockInSteps(callable $change): array
    {
        $steps = $this->actingAs($this->owner)->getJson('/admin/workflows/stock_in/data')->assertOk()->json('live.steps');

        return $change($steps);
    }

    public function test_only_workflow_managers_open_the_screen(): void
    {
        $this->actingAs($this->member('manager@alcea.test'))->get('/admin/workflows')->assertForbidden();
        $this->actingAs($this->member('barista@alcea.test'))->getJson('/admin/workflows/data')->assertForbidden();
        $this->actingAs($this->member('barista@alcea.test'))->patchJson('/admin/workflows/limit', ['approval_limit' => 1])->assertForbidden();

        $this->actingAs($this->owner)->get('/admin/workflows')->assertOk()->assertSee('Workflows');
        $this->actingAs($this->owner)->getJson('/admin/workflows/data')
            ->assertOk()
            ->assertJsonCount(9, 'processes')
            ->assertJsonPath('processes.0.live_version', 1)
            ->assertJsonPath('approval_limit', 100);
        $this->actingAs($this->owner)->getJson('/admin/workflows/nope/data')->assertNotFound();
    }

    public function test_draft_publish_and_old_requests_keep_their_version(): void
    {
        $milk = Inventory::where('name', 'Fresh Milk')->firstOrFail();
        $oldId = $this->actingAs($this->member('barista@alcea.test'))
            ->postJson("/inventory/{$milk->id}/adjust", ['change' => 2])->json('request.id');

        // Add a third step received by a named person (the inspector), with the Employer as fallback.
        $steps = $this->stockInSteps(function (array $steps) {
            $steps[] = ['label' => 'Count check', 'receiver' => ['type' => 'user', 'user_id' => $this->member('inspector@alcea.test')->id, 'fallback' => 'stock.approve'],
                'station' => false, 'when' => 'always', 'self' => 'never', 'due_days' => 1, 'outcomes' => ['approve', 'reject']];

            return $steps;
        });
        $this->actingAs($this->owner)->putJson('/admin/workflows/stock_in/draft', ['steps' => $steps, 'note' => 'Extra count check'])
            ->assertOk()
            ->assertJsonPath('draft.version', 2)
            ->assertJsonPath('draft.steps.2.code', 'count_check')
            ->assertJsonPath('live.version', 1);

        $this->actingAs($this->owner)->postJson('/admin/workflows/stock_in/publish')
            ->assertOk()
            ->assertJsonPath('live.version', 2)
            ->assertJsonPath('draft', null)
            ->assertJsonPath('versions.1.status', WorkflowVersion::RETIRED);

        // The request raised before keeps two steps; a new one gets three.
        $this->assertCount(2, WorkflowRequest::find($oldId)->version->steps);
        $newId = $this->actingAs($this->member('barista@alcea.test'))
            ->postJson("/inventory/{$milk->id}/adjust", ['change' => 1])->json('request.id');
        $this->assertSame(['verify', 'approve', 'count_check'], array_column(WorkflowRequest::find($newId)->version->steps, 'code'));

        $this->assertDatabaseHas('audit_logs', ['event' => 'workflow_setup.published', 'user_id' => $this->owner->id]);
    }

    public function test_bad_steps_are_refused_with_field_errors(): void
    {
        $steps = $this->stockInSteps(function (array $steps) {
            $steps[0]['label'] = '';
            $steps[1]['receiver'] = ['type' => 'permission', 'permission' => 'nope'];
            $steps[1]['due_days'] = 0;

            return $steps;
        });
        $this->actingAs($this->owner)->putJson('/admin/workflows/stock_in/draft', ['steps' => $steps])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['steps.0.label', 'steps.1.permission', 'steps.1.due_days']);
        $this->assertDatabaseMissing('workflow_versions', ['status' => WorkflowVersion::DRAFT]);

        $this->actingAs($this->owner)->putJson('/admin/workflows/stock_in/draft', ['steps' => []])
            ->assertUnprocessable()->assertJsonValidationErrors('steps');
    }

    public function test_form_steps_cannot_be_removed_or_faked(): void
    {
        $live = $this->actingAs($this->owner)->getJson('/admin/workflows/asset_disposal/data')->assertJsonPath('process.required', ['inspect', 'complete'])->json('live.steps');
        $withoutInspect = array_values(array_filter($live, fn ($step) => $step['code'] !== 'inspect'));
        $this->actingAs($this->owner)->putJson('/admin/workflows/asset_disposal/draft', ['steps' => $withoutInspect])
            ->assertUnprocessable()->assertJsonValidationErrors('steps');

        // A step named "Inspect" on a stock process gets its own code, not the disposal form's.
        $steps = $this->stockInSteps(function (array $steps) {
            $steps[] = [...$steps[0], 'code' => 'inspect', 'label' => 'Inspect'];

            return $steps;
        });
        $this->actingAs($this->owner)->putJson('/admin/workflows/stock_in/draft', ['steps' => $steps])
            ->assertOk()->assertJsonPath('draft.steps.2.code', 'inspect_2')->assertJsonMissingPath('draft.steps.2.form');
    }

    public function test_warning_when_nobody_can_receive_and_rollback_by_copy(): void
    {
        // Only Employers hold stock.approve. With a second Employer at the bar and the owner away,
        // a station-bound Approve step has nobody at the kitchen or the store.
        $deputy = User::factory()->create(['name' => 'Deputy', 'role_id' => $this->owner->role_id, 'station' => 'bar']);
        $this->owner->forceFill(['active' => false])->save();
        $this->owner = $deputy;
        $steps = $this->stockInSteps(function (array $steps) {
            $steps[1]['station'] = true;

            return $steps;
        });
        $warnings = $this->actingAs($this->owner)->putJson('/admin/workflows/stock_in/draft', ['steps' => $steps])->assertOk()->json('warnings');
        $this->assertContains('Nobody at Kitchen can receive "Approve" right now.', $warnings);

        $this->actingAs($this->owner)->postJson('/admin/workflows/stock_in/publish')->assertOk();
        $first = WorkflowVersion::where('process', 'stock_in')->where('version', 1)->firstOrFail();
        $this->actingAs($this->owner)->postJson("/admin/workflows/stock_in/versions/{$first->id}/copy")
            ->assertOk()->assertJsonPath('draft.version', 3)->assertJsonPath('draft.steps.1.station', false);
        $this->actingAs($this->owner)->postJson('/admin/workflows/stock_in/publish')->assertOk()->assertJsonPath('live.version', 3);

        // Discarding when there is no draft is harmless.
        $this->actingAs($this->owner)->deleteJson('/admin/workflows/stock_in/draft')->assertOk()->assertJsonPath('draft', null);
        $this->assertSame(3, AuditLog::where('group', 'workflow_setup')->where('event', '!=', 'workflow_setup.draft_saved')->count());
    }

    public function test_approval_limit_is_logged(): void
    {
        $this->actingAs($this->owner)->patchJson('/admin/workflows/limit', ['approval_limit' => 150])->assertOk()->assertJsonPath('approval_limit', 150);
        $log = AuditLog::where('event', 'setting.approval_limit')->firstOrFail();
        $this->assertSame(['approval_limit' => 100], $log->before);
        $this->assertSame(['approval_limit' => 150], $log->after);
    }
}
