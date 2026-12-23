<?php

namespace App\Console\Commands;

use App\Forecasting\Forecaster;
use Illuminate\Console\Command;
use RuntimeException;

/**
 * php artisan forecast:run
 *
 * Forecasts this month and the next two for every item from its monthly usage (ARIMA(1,1,1)).
 * Needs Python with forecasting/requirements.txt installed; set ALCEA_PYTHON if "python3" is not it.
 */
class RunForecast extends Command
{
    protected $signature = 'forecast:run';

    protected $description = 'Forecast monthly usage per item with ARIMA(1,1,1)';

    public function handle(Forecaster $forecaster): int
    {
        try {
            $result = $forecaster->run();
        } catch (RuntimeException $error) {
            $this->error($error->getMessage());

            return self::FAILURE;
        }

        $this->info("{$result['method']}: forecast made for {$result['forecast']} item(s).");
        foreach ($result['skipped'] as $itemId => $reason) {
            $this->line("  skipped item $itemId: $reason");
        }

        return self::SUCCESS;
    }
}
