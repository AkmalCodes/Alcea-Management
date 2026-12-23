<?php

namespace App\Console\Commands;

use App\Forecasting\Forecaster;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * Builds a static copy of Alcea that runs entirely in the browser.
 *
 * The same Blade pages are rendered with alcea.demo = true: they then load
 * public/js/demo-store.js, which keeps the data in localStorage instead of
 * calling Laravel. The result is plain HTML / CSS / JS that GitHub Pages
 * (or any static host) can serve, with no PHP or database behind it.
 *
 *   php artisan demo:build                          -> build/demo
 *   php artisan demo:build --cname=alcea.example.com
 *   php artisan demo:build --forecast    (runs the ARIMA forecast on the sample usage; needs Python)
 */
class BuildDemo extends Command
{
    protected $signature = 'demo:build
        {--out=build/demo : Folder to write the static site to}
        {--cname= : Custom domain to write into a CNAME file for GitHub Pages}
        {--forecast : Run the ARIMA forecast on the sample usage (fails if Python cannot run it)}';

    protected $description = 'Build the static browser-only demo of Alcea';

    /** Blade view => file in the output folder. */
    private const PAGES = [
        'home' => 'index.html',
        'dashboard.dashboard' => 'dashboard/index.html',
        'inventory.inventory_view' => 'inventory/index.html',
        'inventory.inventory_viewitem' => 'inventory/item/index.html',
        'admin.access' => 'admin/access/index.html',
        'admin.workflows' => 'admin/workflows/index.html',
        'admin.logs' => 'admin/logs/index.html',
        'requests.index' => 'requests/index.html',
        'tasks.index' => 'tasks/index.html',
        'requests.show' => 'requests/view/index.html',
        'assets.index' => 'assets/index.html',
        'assets.show' => 'assets/view/index.html',
    ];

    /** public/ folders copied as they are. Uploaded photos are never part of the demo. */
    private const ASSET_FOLDERS = ['css', 'js', 'img'];

    public function handle(): int
    {
        // The folder is wiped first, so it must be a plain relative path inside the project.
        $relative = trim(str_replace('\\', '/', $this->option('out')), '/');
        $out = base_path($relative);
        if ($relative === '' || str_contains($relative, '..') || preg_match('#^[A-Za-z]:#', $relative)
            || in_array(explode('/', $relative)[0], ['app', 'public', 'resources', 'database', 'vendor', 'config', 'routes'], true)) {
            $this->error('The output folder must be inside the project.');

            return self::FAILURE;
        }

        config(['alcea.demo' => true]);

        File::deleteDirectory($out);
        File::ensureDirectoryExists($out);

        foreach (self::PAGES as $view => $file) {
            $this->writeFile("$out/$file", view($view, ['itemId' => null, 'requestId' => null, 'assetId' => null])->render());
            $this->line("  page   $file");
        }
        // GitHub Pages shows 404.html for unknown paths: send people to the home page.
        $this->writeFile("$out/404.html", view('home')->render());

        foreach (self::ASSET_FOLDERS as $folder) {
            File::copyDirectory(public_path($folder), "$out/$folder");
            $this->line("  assets $folder/");
        }

        try {
            $forecast = $this->option('forecast') ? $this->forecast() : [];
        } catch (\RuntimeException $error) {
            $this->error($error->getMessage());

            return self::FAILURE;
        }
        $this->writeFile("$out/js/demo-data.js", $this->demoDataScript($forecast));
        $this->line('  data   js/demo-data.js');

        // No Jekyll processing on GitHub Pages (it would skip some files).
        $this->writeFile("$out/.nojekyll", '');

        if ($cname = $this->option('cname')) {
            $this->writeFile("$out/CNAME", $cname."\n");
            $this->line("  domain $cname");
        }

        $this->info("Static demo written to $out");

        return self::SUCCESS;
    }

    /**
     * The sample stock from database/seeders/data, as a script. Dates stay relative
     * ("expires in 4 days") so the demo looks current whenever someone opens it.
     */
    private function demoDataScript(array $forecast): string
    {
        $data = [
            'items' => require database_path('seeders/data/inventory.php'),
            'actions' => require database_path('seeders/data/actions.php'),
            // 18 months of usage (months_ago) for the usage chart, and assets with their age in months.
            'history' => require database_path('seeders/data/history.php'),
            'assets' => require database_path('seeders/data/assets.php'),
            // item name => [this month, next month, the month after]; empty without --forecast.
            'forecast' => (object) $forecast,
            // Roles, permissions and approval steps: the same config/workflows.json the server reads.
            'rules' => config('workflows'),
            'team' => require database_path('seeders/data/team.php'),
            'approval_limit' => config('alcea.approval_limit_default'),
            // Sample requests replayed on a fresh demo (same story SampleWorkflowSeeder plays in Laravel).
            'story' => require database_path('seeders/data/story.php'),
        ];

        return "/* Generated by `php artisan demo:build`. Do not edit: change database/seeders/data instead. */\n"
            .'window.ALCEA_DEMO_DATA = '.json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE).";\n";
    }

    /**
     * ARIMA forecast of the sample usage, keyed by item name. Months are offsets from "this month",
     * so the demo stays current: the browser turns offset 0 into whatever month it is opened in.
     */
    private function forecast(): array
    {
        $series = [];
        foreach (require database_path('seeders/data/history.php') as $row) {
            if ($row['change'] < 0) {
                $series[$row['item']][18 - $row['months_ago']] = -$row['change']; // oldest first
            }
        }
        $series = array_map(function ($months) {
            ksort($months);

            return array_values($months);
        }, $series);

        $output = app(Forecaster::class)->predict($series);
        $this->line('  model  '.$output['method'].': '.count($output['forecasts']).' items');

        return $output['forecasts'];
    }

    private function writeFile(string $path, string $contents): void
    {
        File::ensureDirectoryExists(dirname($path));
        File::put($path, $contents);
    }
}
