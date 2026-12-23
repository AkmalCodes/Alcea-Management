<?php

namespace Tests\Feature;

use App\Forecasting\Forecaster;
use App\Models\Forecast;
use App\Models\Inventory;
use App\Models\InventoryAction;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use RuntimeException;
use Tests\TestCase;

/**
 * The Laravel half of the forecast: monthly usage in, stored forecasts out.
 * Python is faked here; forecasting/test_forecast.py tests the model itself.
 */
class ForecastTest extends TestCase
{
    use RefreshDatabase;

    private function item(): Inventory
    {
        return Inventory::create([
            'name' => 'Test Beans', 'category' => 'dry', 'station' => 'bar', 'quantity' => 50,
            'unit' => 'kg', 'reorder_level' => 5, 'unit_cost' => 10,
        ]);
    }

    private function action(Inventory $item, float $change, string $when, string $type = 'adjusted'): void
    {
        $action = InventoryAction::create([
            'inventory_id' => $item->id, 'action_type' => $type, 'quantity_changed' => $change,
            'reason_for_action' => 'test', 'performed_by' => 'Test',
        ]);
        $action->forceFill(['created_at' => $when])->save();
    }

    public function test_usage_series_has_full_months_only_with_gaps_as_zero(): void
    {
        $item = $this->item();
        $this->action($item, -4, '2026-08-03 10:00:00');
        $this->action($item, -6, '2026-08-20 10:00:00');   // same month: 10 in August
        $this->action($item, 30, '2026-09-01 10:00:00');   // delivery: not usage
        $this->action($item, -5, '2026-10-15 10:00:00');   // September stays 0
        $this->action($item, -9, '2026-12-02 10:00:00');   // this month: not full yet, left out
        $this->action($item, -2, '2026-11-11 10:00:00', 'removed');

        $series = app(Forecaster::class)->usageSeries(CarbonImmutable::parse('2026-12-23'));

        $this->assertSame([10.0, 0.0, 5.0, 0.0], $series[$item->id]); // Aug, Sep, Oct, Nov
    }

    public function test_run_replaces_forecasts_starting_this_month(): void
    {
        $item = $this->item();
        foreach (range(1, 8) as $monthsAgo) {
            $this->action($item, -10, CarbonImmutable::parse('2026-12-15')->subMonths($monthsAgo)->toDateTimeString());
        }
        Forecast::create(['inventory_id' => $item->id, 'period' => '2020-01', 'quantity' => 1, 'generated_at' => now()]);

        Process::fake(fn () => Process::result(json_encode([
            'method' => 'ARIMA(1,1,1)',
            'forecasts' => [(string) $item->id => [11.5, 12, 12.25]],
            'skipped' => [],
        ])));

        $result = app(Forecaster::class)->run(CarbonImmutable::parse('2026-12-23'));

        $this->assertSame(1, $result['forecast']);
        $this->assertSame(
            [['period' => '2026-12', 'quantity' => 11.5], ['period' => '2027-01', 'quantity' => 12.0], ['period' => '2027-02', 'quantity' => 12.25]],
            Forecast::orderBy('period')->get(['period', 'quantity'])->toArray()
        );
        Process::assertRan(function (PendingProcess $process) use ($item) {
            $input = json_decode($process->input, true);

            return str_ends_with(end($process->command), 'forecast.py')
                && $input['periods'] === 3 && count($input['series'][$item->id]) === 8;
        });
    }

    public function test_a_failing_script_keeps_the_old_forecast(): void
    {
        $item = $this->item();
        $this->action($item, -3, '2026-11-11 10:00:00');
        Forecast::create(['inventory_id' => $item->id, 'period' => '2026-12', 'quantity' => 4, 'generated_at' => now()]);
        Process::fake(fn () => Process::result('', 'ModuleNotFoundError: No module named pmdarima', 1));

        try {
            app(Forecaster::class)->run(CarbonImmutable::parse('2026-12-23'));
            $this->fail('Expected the run to fail.');
        } catch (RuntimeException $error) {
            $this->assertStringContainsString('pmdarima', $error->getMessage());
        }
        $this->assertSame(1, Forecast::count());
        $this->artisan('forecast:run')->assertFailed();
    }

    public function test_item_page_and_dashboard_show_the_forecast(): void
    {
        $this->seed(DatabaseSeeder::class);
        $owner = User::where('email', 'owner@alcea.test')->firstOrFail();
        $milk = Inventory::where('name', 'Fresh Milk')->firstOrFail(); // 18 l in stock
        Forecast::create(['inventory_id' => $milk->id, 'period' => now()->format('Y-m'), 'quantity' => 150, 'generated_at' => now()]);

        $item = $this->actingAs($owner)->getJson("/inventory/{$milk->id}/data")->assertOk();
        $this->assertSame(150.0, (float) $item->json('forecast.0.quantity'));
        $this->assertCount(12, $item->json('usage'));

        $dashboard = $this->actingAs($owner)->getJson('/dashboard/data')->assertOk();
        $row = collect($dashboard->json('forecast'))->firstWhere('name', 'Fresh Milk');
        $this->assertSame(3, $row['days_left']); // 18 / (150 / 30)
        $this->assertTrue($row['reorder']);
    }
}
