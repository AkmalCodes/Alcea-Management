<?php

namespace Tests\Feature;

use App\Models\Inventory;
use App\Models\InventoryAction;
use App\Models\User;
use Database\Seeders\RolesTableSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class InventoryTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesTableSeeder::class);
        // The owner: their own requests are applied at once, so these tests see the change straight away.
        // The request steps themselves are tested in WorkflowTest.
        $this->user = User::factory()->role('employer')->create(['name' => 'Daniel']);
        $this->actingAs($this->user);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(public_path('uploads/items/testing'));
        parent::tearDown();
    }

    private function item(array $overrides = []): Inventory
    {
        return Inventory::create(array_merge([
            'name' => 'Fresh Milk',
            'category' => 'wet',
            'quantity' => 10,
            'unit' => 'liters',
            'reorder_level' => 4,
            'storage_location' => 'Bar chiller',
            'supplier_name' => 'Dairy Best',
        ], $overrides));
    }

    private function validFields(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Oat Milk',
            'category' => 'wet',
            'station' => 'bar',
            'quantity' => 6,
            'unit' => 'liters',
        ], $overrides);
    }

    // ---------- list ----------

    public function test_list_page_and_json(): void
    {
        $this->get('/inventory')->assertOk()->assertSee('inventory-rows', false);

        $this->item(['name' => 'Zucchini']);
        $this->item(['name' => 'Apple Juice']);

        $this->getJson('/inventory')
            ->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('items.0.name', 'Apple Juice')
            ->assertJsonStructure(['items' => [['id', 'name', 'image_url', 'is_low_stock', 'expires_soon']], 'meta' => ['current_page', 'last_page']]);
    }

    public function test_list_filters_by_category_search_and_stock(): void
    {
        $this->item(['name' => 'Fresh Milk', 'category' => 'wet', 'quantity' => 2, 'reorder_level' => 4]);
        $this->item(['name' => 'Arabica Beans', 'category' => 'dry', 'quantity' => 12, 'reorder_level' => 5, 'supplier_name' => 'Bean Origin']);
        $this->item(['name' => 'Croissant Dough', 'category' => 'frozen', 'quantity' => 40, 'reorder_level' => 0, 'expiration_date' => now()->addDays(3)]);

        $this->getJson('/inventory?category=dry')->assertJsonPath('meta.total', 1)->assertJsonPath('items.0.name', 'Arabica Beans');
        $this->getJson('/inventory?category=DRY')->assertJsonPath('meta.total', 1);
        $this->getJson('/inventory?search=bean%20origin')->assertJsonPath('items.0.name', 'Arabica Beans');
        $this->getJson('/inventory?search=chiller')->assertJsonPath('meta.total', 3);
        $this->getJson('/inventory?stock=low')->assertJsonPath('meta.total', 1)->assertJsonPath('items.0.name', 'Fresh Milk');
        $this->getJson('/inventory?stock=expiring')->assertJsonPath('meta.total', 1)->assertJsonPath('items.0.name', 'Croissant Dough');
    }

    public function test_search_treats_percent_as_text(): void
    {
        $this->item(['name' => 'Cocoa 70% dark']);
        $this->item(['name' => 'Sugar']);

        $this->getJson('/inventory?search=%25')->assertJsonPath('meta.total', 1);
    }

    public function test_list_is_paginated_by_ten(): void
    {
        foreach (range(1, 12) as $number) {
            $this->item(['name' => sprintf('Item %02d', $number)]);
        }

        $this->getJson('/inventory?page=2')
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonCount(2, 'items');
    }

    // ---------- add ----------

    public function test_add_requires_the_main_fields(): void
    {
        $this->postJson('/inventory', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'category', 'station', 'quantity', 'unit']);

        $this->postJson('/inventory', $this->validFields(['category' => 'spicy', 'quantity' => -1]))
            ->assertJsonValidationErrors(['category', 'quantity']);
    }

    public function test_add_item_without_optional_fields(): void
    {
        // Before: reorder_level and storage_location were NOT NULL, so this crashed.
        $this->postJson('/inventory', $this->validFields(['category' => 'Wet']))
            ->assertCreated()
            ->assertJsonPath('item.category', 'wet')
            ->assertJsonPath('item.reorder_level', 0)
            ->assertJsonPath('item.image_url', '/img/items/wet.svg');

        $this->assertDatabaseHas('inventory_actions', [
            'action_type' => 'added',
            'quantity_changed' => 6,
            'performed_by' => 'Daniel',
        ]);
    }

    public function test_add_item_with_photo(): void
    {
        $response = $this->post('/inventory', $this->validFields([
            'image' => UploadedFile::fake()->image('milk.jpg', 200, 200),
        ]), ['Accept' => 'application/json'])->assertCreated();

        $imageUrl = $response->json('item.image_url');
        $this->assertStringStartsWith('/uploads/items/', $imageUrl);
        $this->assertFileExists(public_path(ltrim($imageUrl, '/')));
        File::delete(public_path(ltrim($imageUrl, '/')));
    }

    public function test_photo_must_be_an_image(): void
    {
        $this->post('/inventory', $this->validFields([
            'image' => UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf'),
        ]), ['Accept' => 'application/json'])->assertJsonValidationErrors('image');
    }

    // ---------- edit ----------

    public function test_stock_count_logs_the_difference_and_edit_ignores_quantity(): void
    {
        // Before: the edit form logged action_type "update", which the table refuses. Now an edit never
        // changes the stock level; a stock count does, and logs the real difference.
        $item = $this->item(['quantity' => 10]);

        $this->patchJson("/inventory/{$item->id}", $this->validFields(['name' => 'Fresh Milk', 'quantity' => 99]))
            ->assertOk()->assertJsonPath('item.quantity', 10);
        $this->postJson("/inventory/{$item->id}/count", ['counted' => 10])->assertJsonValidationErrors('counted');
        $this->postJson("/inventory/{$item->id}/count", ['counted' => 7.5])
            ->assertOk()
            ->assertJsonPath('item.quantity', 7.5)
            ->assertJsonPath('request.status', 'approved');

        $this->assertDatabaseHas('inventory_actions', [
            'inventory_id' => $item->id,
            'action_type' => 'adjusted',
            'quantity_changed' => -2.5,
        ]);
    }

    public function test_edit_without_quantity_change_logs_nothing(): void
    {
        $item = $this->item(['quantity' => 10]);

        $this->patchJson("/inventory/{$item->id}", $this->validFields(['name' => 'Renamed', 'quantity' => 10]))->assertOk();

        $this->assertSame(0, InventoryAction::count());
        $this->assertSame('Renamed', $item->fresh()->name);
    }

    public function test_edit_can_replace_and_remove_the_photo(): void
    {
        $item = $this->item();

        $first = $this->post("/inventory/{$item->id}", $this->validFields([
            '_method' => 'PATCH',
            'image' => UploadedFile::fake()->image('a.png'),
        ]), ['Accept' => 'application/json'])->assertOk()->json('item.image_url');

        $second = $this->post("/inventory/{$item->id}", $this->validFields([
            '_method' => 'PATCH',
            'image' => UploadedFile::fake()->image('b.png'),
        ]), ['Accept' => 'application/json'])->assertOk()->json('item.image_url');

        $this->assertFileDoesNotExist(public_path(ltrim($first, '/')));
        $this->assertFileExists(public_path(ltrim($second, '/')));

        $this->patchJson("/inventory/{$item->id}", $this->validFields(['remove_image' => true]))
            ->assertJsonPath('item.image_url', '/img/items/wet.svg');
        $this->assertFileDoesNotExist(public_path(ltrim($second, '/')));
    }

    // ---------- + / - ----------

    public function test_stock_in_and_out(): void
    {
        $item = $this->item(['quantity' => 10]);

        $this->postJson("/inventory/{$item->id}/adjust", ['change' => 5, 'reason' => 'Delivery'])
            ->assertOk()->assertJsonPath('item.quantity', 15);
        $this->postJson("/inventory/{$item->id}/adjust", ['change' => -3.25])
            ->assertOk()->assertJsonPath('item.quantity', 11.75);

        // The history line carries the request number (PREFIX/0001/YY).
        $year = now()->format('y');
        $this->assertDatabaseHas('inventory_actions', ['quantity_changed' => 5, 'reason_for_action' => "Delivery · SIN/0001/$year"]);
        $this->assertDatabaseHas('inventory_actions', ['quantity_changed' => -3.25, 'reason_for_action' => "Stock used · SOUT/0001/$year"]);
    }

    public function test_stock_cannot_go_below_zero_or_change_by_zero(): void
    {
        $item = $this->item(['quantity' => 2]);

        $this->postJson("/inventory/{$item->id}/adjust", ['change' => -3])
            ->assertUnprocessable()->assertJsonValidationErrors('change');
        $this->postJson("/inventory/{$item->id}/adjust", ['change' => 0])
            ->assertJsonValidationErrors('change');

        $this->assertSame(2.0, $item->fresh()->quantity);
    }

    // ---------- delete / show ----------

    public function test_delete_is_soft_and_logged(): void
    {
        $item = $this->item(['quantity' => 4]);

        $this->deleteJson("/inventory/{$item->id}")->assertOk();

        $this->assertSoftDeleted('inventory', ['id' => $item->id]);
        $this->assertDatabaseHas('inventory_actions', ['inventory_id' => $item->id, 'action_type' => 'removed', 'quantity_changed' => -4]);
        $this->getJson("/inventory/{$item->id}/data")->assertNotFound()->assertJson(['message' => 'That item no longer exists.']);
        $this->getJson('/inventory')->assertJsonPath('meta.total', 0);
    }

    public function test_item_page_and_data(): void
    {
        $item = $this->item();
        $this->postJson("/inventory/{$item->id}/adjust", ['change' => 1]);

        $this->get("/inventory/{$item->id}")->assertOk()->assertSee('data-item-id="'.$item->id.'"', false);
        $this->getJson("/inventory/{$item->id}/data")
            ->assertOk()
            ->assertJsonPath('item.name', 'Fresh Milk')
            ->assertJsonCount(1, 'history');
        $this->get('/inventory/999')->assertNotFound();
    }

    public function test_low_stock_and_expiry_flags(): void
    {
        $this->assertTrue($this->item(['quantity' => 4, 'reorder_level' => 4])->is_low_stock);
        $this->assertFalse($this->item(['quantity' => 5, 'reorder_level' => 4])->is_low_stock);
        $this->assertFalse($this->item(['quantity' => 0, 'reorder_level' => 0])->is_low_stock);
        $this->assertTrue($this->item(['expiration_date' => now()->addDays(7)])->expires_soon);
        $this->assertFalse($this->item(['expiration_date' => now()->addDays(8)])->expires_soon);
    }
}
