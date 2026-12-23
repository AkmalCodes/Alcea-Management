<?php

namespace Tests\Feature;

use App\Models\Inventory;
use App\Models\Setting;
use App\Models\User;
use App\Models\WorkflowRequest;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Stock and item changes as requests, played by the sample team:
 * the barista raises, the bar manager verifies, the owner approves big ones.
 */
class WorkflowTest extends TestCase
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

    private function milk(): Inventory
    {
        return Inventory::where('name', 'Fresh Milk')->firstOrFail(); // bar, RM7.50 a liter, 18 in stock
    }

    public function test_small_stock_in_by_a_barista_ends_with_the_bar_manager(): void
    {
        $milk = $this->milk();
        $barista = $this->member('barista@alcea.test');

        $response = $this->actingAs($barista)->postJson("/inventory/{$milk->id}/adjust", ['change' => 4, 'reason' => 'Delivery'])
            ->assertOk()
            ->assertJsonPath('request.status', 'pending')
            ->assertJsonPath('request.current_step', 'verify')
            ->assertJsonPath('request.waiting_for', ['Aisyah Rahman', 'Daniel Lee'])
            ->assertJsonPath('item.quantity', 18); // nothing changes yet
        $year = now()->format('y');
        $this->assertSame("SIN/0001/$year", $response->json('request.ref_no'));
        $this->assertStringContainsString('Waiting for Verify: Aisyah Rahman or Daniel Lee.', $response->json('message'));
        $id = $response->json('request.id');

        // The barista cannot verify their own request; the kitchen manager is at the wrong station.
        $this->actingAs($barista)->postJson("/requests/$id/act", ['decision' => 'approve'])->assertForbidden();
        $this->actingAs($this->member('kitchen@alcea.test'))->postJson("/requests/$id/act", ['decision' => 'approve'])->assertForbidden();

        // RM30 is under the RM100 limit: the bar manager's approval is the last step.
        $this->actingAs($this->member('manager@alcea.test'))->getJson('/requests/list?tab=tasks')->assertJsonPath('meta.total', 1);
        $this->actingAs($this->member('manager@alcea.test'))->postJson("/requests/$id/act", ['decision' => 'approve', 'remark' => 'Checked the delivery note'])
            ->assertOk()
            ->assertJsonPath('request.status', 'approved')
            ->assertJsonPath('request.steps.0.state', 'done')
            ->assertJsonPath('request.steps.1.state', 'not_needed');
        $this->assertSame(22.0, $milk->fresh()->quantity);
        $this->assertDatabaseHas('inventory_actions', ['inventory_id' => $milk->id, 'quantity_changed' => 4, 'performed_by' => 'Aina Zulkifli']);
    }

    public function test_big_stock_out_goes_up_to_the_owner(): void
    {
        $milk = $this->milk();
        $id = $this->actingAs($this->member('barista@alcea.test'))
            ->postJson("/inventory/{$milk->id}/adjust", ['change' => -16, 'reason' => 'Spoiled']) // RM120
            ->json('request.id');

        $this->actingAs($this->member('manager@alcea.test'))->postJson("/requests/$id/act", ['decision' => 'approve'])
            ->assertJsonPath('request.status', 'pending')
            ->assertJsonPath('request.current_step', 'approve')
            ->assertJsonPath('request.waiting_for', ['Aisyah Rahman']);
        $this->assertSame(18.0, $milk->fresh()->quantity);

        // Meanwhile someone uses 5 liters: the owner's approval is checked against the stock at that moment.
        $milk->update(['quantity' => 10]);
        $this->actingAs($this->member('owner@alcea.test'))->postJson("/requests/$id/act", ['decision' => 'approve'])
            ->assertUnprocessable()->assertJsonValidationErrors('change');
        $this->assertSame('approve', WorkflowRequest::find($id)->current_step); // nothing was recorded

        $milk->update(['quantity' => 18]);
        $this->actingAs($this->member('owner@alcea.test'))->postJson("/requests/$id/act", ['decision' => 'approve'])
            ->assertOk()->assertJsonPath('request.status', 'approved');
        $this->assertSame(2.0, $milk->fresh()->quantity);
    }

    public function test_managers_own_request_and_owners_own_request_skip_steps(): void
    {
        $milk = $this->milk();

        $this->actingAs($this->member('manager@alcea.test'))->postJson("/inventory/{$milk->id}/adjust", ['change' => 2])
            ->assertJsonPath('request.status', 'approved')
            ->assertJsonPath('item.quantity', 20);

        $response = $this->actingAs($this->member('manager@alcea.test'))->postJson("/inventory/{$milk->id}/adjust", ['change' => 20]) // RM150
            ->assertJsonPath('request.status', 'pending')
            ->assertJsonPath('request.current_step', 'approve');
        $detail = $this->getJson('/requests/'.$response->json('request.id').'/data')->json('request');
        $this->assertSame('auto', $detail['steps'][0]['state']);
        $this->assertSame("Requester's own authority", collect($detail['actions'])->firstWhere('decision', 'auto')['remark']);

        $this->actingAs($this->member('owner@alcea.test'))->postJson("/inventory/{$milk->id}/adjust", ['change' => -20])
            ->assertJsonPath('request.status', 'approved')
            ->assertJsonPath('item.quantity', 0);
    }

    public function test_return_resubmit_with_a_new_amount_and_cancel(): void
    {
        $milk = $this->milk();
        $barista = $this->member('barista@alcea.test');
        $manager = $this->member('manager@alcea.test');
        $id = $this->actingAs($barista)->postJson("/inventory/{$milk->id}/adjust", ['change' => 3])->json('request.id');

        $this->actingAs($manager)->postJson("/requests/$id/act", ['decision' => 'return'])->assertJsonValidationErrors('remark');
        $this->actingAs($manager)->postJson("/requests/$id/act", ['decision' => 'return', 'remark' => 'The note says 2 liters'])
            ->assertJsonPath('request.status', 'returned')
            ->assertJsonPath('message', "SIN/0001/".now()->format('y')." returned to Aina Zulkifli.");

        $this->actingAs($barista)->getJson('/requests/counts')->assertJsonPath('returned', 1);
        $this->actingAs($manager)->postJson("/requests/$id/resubmit")->assertForbidden();
        $this->actingAs($barista)->postJson("/requests/$id/resubmit", ['amount' => 2, 'remark' => 'Fixed'])
            ->assertJsonPath('request.status', 'pending')
            ->assertJsonPath('request.payload.change', 2)
            ->assertJsonPath('request.value', 15);

        $this->actingAs($barista)->postJson("/requests/$id/cancel")->assertJsonPath('request.status', 'cancelled');
        $this->actingAs($manager)->postJson("/requests/$id/act", ['decision' => 'approve'])->assertUnprocessable();
        $this->assertSame(18.0, $milk->fresh()->quantity);
    }

    public function test_reject_needs_a_reason_and_changes_nothing(): void
    {
        $milk = $this->milk();
        $id = $this->actingAs($this->member('barista@alcea.test'))->deleteJson("/inventory/{$milk->id}", ['reason' => 'Not used'])->json('request.id');

        $this->actingAs($this->member('manager@alcea.test'))->postJson("/requests/$id/act", ['decision' => 'reject'])->assertJsonValidationErrors('remark');
        $this->actingAs($this->member('manager@alcea.test'))->postJson("/requests/$id/act", ['decision' => 'reject', 'remark' => 'We still sell lattes'])
            ->assertJsonPath('request.status', 'rejected');
        $this->assertNotSoftDeleted('inventory', ['id' => $milk->id]);
    }

    public function test_new_item_needs_manager_and_owner(): void
    {
        $chef = $this->member('chef@alcea.test');
        $response = $this->actingAs($chef)->postJson('/inventory', [
            'name' => 'Pandan Leaves', 'category' => 'wet', 'station' => 'kitchen', 'quantity' => 2, 'unit' => 'bunches', 'unit_cost' => 3,
        ])->assertCreated()->assertJsonPath('request.current_step', 'verify')->assertJsonPath('item', null);
        $id = $response->json('request.id');
        $this->assertDatabaseMissing('inventory', ['name' => 'Pandan Leaves']);

        $this->actingAs($this->member('kitchen@alcea.test'))->postJson("/requests/$id/act", ['decision' => 'approve'])
            ->assertJsonPath('request.current_step', 'approve');
        $this->actingAs($this->member('owner@alcea.test'))->postJson("/requests/$id/act", ['decision' => 'approve'])
            ->assertJsonPath('request.status', 'approved');

        $item = Inventory::where('name', 'Pandan Leaves')->firstOrFail();
        $this->assertSame('kitchen', $item->station);
        $this->assertSame($item->id, WorkflowRequest::find($id)->subject_id);
    }

    public function test_edit_request_lists_only_changed_fields(): void
    {
        $milk = $this->milk();
        $fields = ['name' => 'Fresh Milk', 'category' => 'wet', 'station' => 'bar', 'unit' => 'liters', 'unit_cost' => 8.5,
            'reorder_level' => 10, 'storage_location' => 'Bar chiller', 'supplier_name' => $milk->supplier_name,
            'supplier_contact' => $milk->supplier_contact, 'description' => $milk->description];

        $response = $this->actingAs($this->member('barista@alcea.test'))->patchJson("/inventory/{$milk->id}", $fields)->assertOk();
        $this->assertSame(['unit_cost'], array_keys($response->json('request') ? WorkflowRequest::find($response->json('request.id'))->payload['changes'] : []));
        $this->assertEquals(18.0, $response->json('request.value')); // RM1 more per liter x 18 liters

        $this->actingAs($this->member('barista@alcea.test'))->patchJson("/inventory/{$milk->id}", [...$fields, 'unit_cost' => 7.5])
            ->assertJsonValidationErrors('name'); // nothing changed
    }

    public function test_approval_limit_setting_changes_the_route(): void
    {
        Setting::put(Setting::APPROVAL_LIMIT, 10);
        $milk = $this->milk();
        $this->actingAs($this->member('barista@alcea.test'))->postJson("/inventory/{$milk->id}/adjust", ['change' => 2]) // RM15
            ->assertJsonPath('request.status', 'pending');
        $request = WorkflowRequest::latest('id')->first();
        $this->assertSame(['verify', 'approve'], $request->route);
    }

    public function test_request_visibility(): void
    {
        $milk = $this->milk();
        $id = $this->actingAs($this->member('barista@alcea.test'))->postJson("/inventory/{$milk->id}/adjust", ['change' => 1])->json('request.id');

        $this->actingAs($this->member('chef@alcea.test'))->getJson("/requests/$id/data")->assertForbidden();
        $this->actingAs($this->member('chef@alcea.test'))->getJson('/requests/list?tab=all')->assertJsonPath('meta.total', 0);
        $this->actingAs($this->member('inspector@alcea.test'))->getJson("/requests/$id/data")->assertOk();
        $this->actingAs($this->member('barista@alcea.test'))->getJson('/requests/list?tab=mine')->assertJsonPath('meta.total', 1);
        $this->actingAs($this->member('barista@alcea.test'))->get("/requests/$id")->assertOk();
    }
}
