<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Asset life cycle: register (owner approves), damage report (station manager assesses),
 * disposal (inspector, owner, then the station manager completes it with proof).
 */
class AssetTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    protected function tearDown(): void
    {
        foreach (Asset::whereNotNull('disposal')->get() as $asset) {
            File::delete(public_path($asset->disposal['photo'] ?? 'none'));
        }
        parent::tearDown();
    }

    private function member(string $email): User
    {
        return User::where('email', $email)->firstOrFail();
    }

    public function test_register_asset_gets_the_request_number_as_tag(): void
    {
        $manager = $this->member('manager@alcea.test');
        $this->actingAs($this->member('barista@alcea.test'))->postJson('/assets', ['name' => 'Milk frother'])->assertForbidden();

        $id = $this->actingAs($manager)->postJson('/assets', [
            'name' => 'Milk Frother', 'type' => 'appliance', 'station' => 'bar', 'cost' => 480, 'purchase_date' => now()->toDateString(),
        ])->assertCreated()->assertJsonPath('request.current_step', 'approve')->json('request.id');
        $this->assertDatabaseMissing('assets', ['name' => 'Milk Frother']);

        $this->actingAs($this->member('owner@alcea.test'))->postJson("/requests/$id/act", ['decision' => 'approve'])
            ->assertJsonPath('request.status', 'approved');
        $asset = Asset::where('name', 'Milk Frother')->firstOrFail();
        $this->assertSame('AST/0001/'.now()->format('y'), $asset->tag);
        $this->assertSame('active', $asset->status);
    }

    public function test_damage_report_repair_or_write_off(): void
    {
        $grinder = Asset::where('name', 'Coffee Grinder')->firstOrFail();
        $barista = $this->member('barista@alcea.test');
        $manager = $this->member('manager@alcea.test');

        $id = $this->actingAs($barista)->postJson("/assets/{$grinder->id}/damage", ['reason' => 'Burrs grinding unevenly'])
            ->assertOk()->assertJsonPath('request.current_step', 'assess')->json('request.id');
        $this->assertSame('damaged', $grinder->fresh()->status);
        $this->actingAs($barista)->postJson("/assets/{$grinder->id}/damage", ['reason' => 'Again'])->assertJsonValidationErrors('asset');

        $this->actingAs($this->member('kitchen@alcea.test'))->postJson("/requests/$id/act", ['decision' => 'approve'])->assertForbidden();
        $this->actingAs($manager)->postJson("/requests/$id/act", ['decision' => 'approve'])->assertJsonValidationErrors('outcome');
        $this->actingAs($manager)->getJson("/requests/$id/data")->assertJsonPath('request.step_form', 'assess');
        $this->actingAs($manager)->postJson("/requests/$id/act", ['decision' => 'approve', 'fields' => ['outcome' => 'repair'], 'remark' => 'New burrs fitted'])
            ->assertJsonPath('request.status', 'approved');
        $this->assertSame('active', $grinder->fresh()->status);

        // A second report, written off this time; a rejected report puts the status back.
        $second = $this->actingAs($barista)->postJson("/assets/{$grinder->id}/damage", ['reason' => 'Motor burnt'])->json('request.id');
        $this->actingAs($manager)->postJson("/requests/$second/act", ['decision' => 'approve', 'fields' => ['outcome' => 'write_off']]);
        $this->assertSame('damaged', $grinder->fresh()->status);

        $chiller = Asset::where('name', 'Under-counter Chiller')->firstOrFail();
        $third = $this->actingAs($barista)->postJson("/assets/{$chiller->id}/damage", ['reason' => 'Noisy'])->json('request.id');
        $this->actingAs($manager)->postJson("/requests/$third/act", ['decision' => 'reject', 'remark' => 'Normal compressor noise']);
        $this->assertSame('active', $chiller->fresh()->status);
    }

    public function test_full_disposal_chain(): void
    {
        $blender = Asset::where('name', 'Commercial Blender')->firstOrFail(); // kitchen, damaged
        $kitchenManager = $this->member('kitchen@alcea.test');
        $inspector = $this->member('inspector@alcea.test');
        $owner = $this->member('owner@alcea.test');

        $this->actingAs($this->member('chef@alcea.test'))->postJson("/assets/{$blender->id}/dispose", ['method' => 'sell', 'reason' => 'x'])->assertForbidden();
        $id = $this->actingAs($kitchenManager)->postJson("/assets/{$blender->id}/dispose", ['method' => 'sell', 'reason' => 'Motor cannot be repaired'])
            ->assertOk()->assertJsonPath('request.current_step', 'inspect')->assertJsonPath('request.waiting_for', ['Aisyah Rahman', 'Hafiz Osman']) // the owner holds every permission
            ->json('request.id');
        $this->assertSame('disposal_pending', $blender->fresh()->status);

        // Inspect: never the requester, and a finding is required.
        $this->actingAs($kitchenManager)->postJson("/requests/$id/act", ['decision' => 'approve'])->assertForbidden();
        $this->actingAs($inspector)->postJson("/requests/$id/act", ['decision' => 'approve'])->assertJsonValidationErrors('remark');
        $this->actingAs($inspector)->postJson("/requests/$id/act", ['decision' => 'approve', 'remark' => 'Motor seized, housing cracked'])
            ->assertJsonPath('request.current_step', 'approve');

        $this->actingAs($kitchenManager)->postJson("/requests/$id/act", ['decision' => 'approve'])->assertForbidden();
        $this->actingAs($owner)->postJson("/requests/$id/act", ['decision' => 'approve'])->assertJsonPath('request.current_step', 'complete');

        // Complete: the sale needs a price, a receipt number and a photo.
        $this->actingAs($kitchenManager)->postJson("/requests/$id/act", ['decision' => 'approve', 'fields' => ['method' => 'sell']])
            ->assertJsonValidationErrors(['sale_price', 'receipt_no', 'photo']);
        $this->actingAs($kitchenManager)->post("/requests/$id/act", [
            'decision' => 'approve',
            'fields' => ['method' => 'sell', 'sale_price' => 120, 'receipt_no' => 'R-2231'],
            'photo' => UploadedFile::fake()->image('proof.jpg'),
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('request.status', 'approved');

        $blender->refresh();
        $this->assertSame('disposed', $blender->status);
        $this->assertSame('sell', $blender->disposal['method']);
        $this->assertSame(120, $blender->disposal['sale_price']);
        $this->assertFileExists(public_path($blender->disposal['photo']));
        $this->actingAs($owner)->getJson("/assets/{$blender->id}/data")->assertJsonCount(1, 'requests');
    }

    public function test_cancelled_disposal_puts_the_status_back(): void
    {
        $oven = Asset::where('name', 'Convection Oven')->firstOrFail();
        $id = $this->actingAs($this->member('kitchen@alcea.test'))->postJson("/assets/{$oven->id}/dispose", ['method' => 'donate', 'reason' => 'Replacing it'])->json('request.id');
        $this->assertSame('disposal_pending', $oven->fresh()->status);
        $this->actingAs($this->member('kitchen@alcea.test'))->postJson("/assets/{$oven->id}/dispose", ['method' => 'donate', 'reason' => 'Twice'])
            ->assertJsonValidationErrors('asset');

        $this->actingAs($this->member('kitchen@alcea.test'))->postJson("/requests/$id/cancel")->assertJsonPath('request.status', 'cancelled');
        $this->assertSame('active', $oven->fresh()->status);
    }

    public function test_asset_list_filters(): void
    {
        $this->actingAs($this->member('barista@alcea.test'))->getJson('/assets')
            ->assertOk()->assertJsonPath('meta.total', 8)->assertJsonPath('counts.damaged', 1);
        $this->getJson('/assets?status=damaged')->assertJsonPath('items.0.name', 'Commercial Blender');
        $this->getJson('/assets?search=0007')->assertJsonPath('items.0.name', 'POS Tablet and Stand');
    }
}
