<?php

namespace App\Forecasting;

use App\Models\Forecast;
use App\Models\Inventory;
use App\Models\InventoryAction;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use RuntimeException;

/**
 * Monthly demand forecast per item. PHP prepares the usage per month; the ARIMA(1,1,1) model
 * itself runs in Python (forecasting/forecast.py, from the final-year project), called with JSON
 * on stdin / stdout. The Python to use is config('alcea.python') (ALCEA_PYTHON, default "python3").
 */
class Forecaster
{
    public const PERIODS = 3;     // this month and the next two
    public const MIN_MONTHS = 6;  // less history than this: no forecast
    public const MAX_MONTHS = 24; // only the last two years are used

    /**
     * Stock used per full calendar month for each live item, oldest first, with empty months as 0.
     * "Used" = stock-outs (negative adjustments); deliveries and counts going up are not usage.
     *
     * @return array<int, array<int, float>> item id => monthly totals
     */
    public function usageSeries(?CarbonImmutable $today = null): array
    {
        $thisMonth = ($today ?? CarbonImmutable::now())->startOfMonth();
        $from = $thisMonth->subMonthsNoOverflow(self::MAX_MONTHS);

        $totals = [];
        InventoryAction::query()
            ->where('action_type', 'adjusted')
            ->where('quantity_changed', '<', 0)
            ->where('created_at', '>=', $from)
            ->where('created_at', '<', $thisMonth) // full months only
            ->whereIn('inventory_id', Inventory::query()->select('id'))
            ->get(['inventory_id', 'quantity_changed', 'created_at'])
            ->each(function ($action) use (&$totals) {
                $month = $action->created_at->format('Y-m');
                $totals[$action->inventory_id][$month] = ($totals[$action->inventory_id][$month] ?? 0) - $action->quantity_changed;
            });

        $series = [];
        foreach ($totals as $itemId => $months) {
            // From the first month the item was used up to last month, filling the gaps with 0.
            $month = CarbonImmutable::createFromFormat('Y-m-d', min(array_keys($months)).'-01')->startOfMonth();
            $values = [];
            while ($month < $thisMonth) {
                $values[] = round($months[$month->format('Y-m')] ?? 0, 2);
                $month = $month->addMonthNoOverflow();
            }
            $series[$itemId] = $values;
        }

        return $series;
    }

    /**
     * Run the Python model on monthly series.
     *
     * @param  array<int|string, array<int, float>>  $series
     * @return array{method: string, forecasts: array<string, array<int, float>>, skipped: array<string, string>}
     */
    public function predict(array $series): array
    {
        if ($series === []) {
            return ['method' => 'ARIMA(1,1,1)', 'forecasts' => [], 'skipped' => []];
        }

        $python = config('alcea.python');
        $result = Process::timeout(300)
            ->input(json_encode(['periods' => self::PERIODS, 'min_months' => self::MIN_MONTHS, 'series' => (object) $series]))
            ->run([$python, base_path('forecasting/forecast.py')]);

        $output = json_decode($result->output(), true);
        if (! $result->successful() || ! is_array($output) || ! isset($output['forecasts'])) {
            $reason = $output['error'] ?? trim($result->errorOutput()) ?: 'no output';
            throw new RuntimeException("The forecast script failed ($python): $reason");
        }

        return $output;
    }

    /**
     * Forecast every item and replace the stored forecasts.
     *
     * @return array{forecast: int, skipped: array<string, string>, method: string}
     */
    public function run(?CarbonImmutable $today = null): array
    {
        $today ??= CarbonImmutable::now();
        $output = $this->predict($this->usageSeries($today));
        $thisMonth = $today->startOfMonth();

        DB::transaction(function () use ($output, $thisMonth) {
            Forecast::query()->delete(); // a fresh run replaces the old one completely
            foreach ($output['forecasts'] as $itemId => $values) {
                foreach (array_values($values) as $offset => $quantity) {
                    Forecast::create([
                        'inventory_id' => (int) $itemId,
                        'period' => $thisMonth->addMonthsNoOverflow($offset)->format('Y-m'),
                        'quantity' => $quantity,
                        'method' => $output['method'],
                        'generated_at' => now(),
                    ]);
                }
            }
        });

        return ['forecast' => count($output['forecasts']), 'skipped' => $output['skipped'], 'method' => $output['method']];
    }
}
