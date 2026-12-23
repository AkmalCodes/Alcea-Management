<?php

/*
| 18 months of monthly usage per item, so the ARIMA forecast has something to learn from.
| Each month has a delivery and a usage total of the same size, so the stock level and the
| "history adds up" check are not affected. The numbers are made up but repeatable: a fixed
| random seed, a gentle upward trend, a yearly peak around December (festive season) and noise.
|
| Dates are relative to today (the 15th of each of the last 18 full months), like the other seed data.
| Shared by InventoryTableSeeder and the demo:build command.
*/

// item => typical usage per month
$monthlyUsage = [
    'Arabica Beans (House Blend)' => 40, 'Robusta Beans' => 12, 'Matcha Powder' => 2.5, 'Cocoa Powder' => 4,
    'Brown Sugar' => 10, 'All-purpose Flour' => 30, 'Paper Cups 12oz' => 1500, 'Fresh Milk' => 160,
    'Oat Milk' => 30, 'Whipping Cream' => 9, 'Caramel Syrup' => 6, 'Vanilla Syrup' => 5, 'Eggs' => 360,
    'Croissant Dough' => 300, 'Chicken Breast' => 25, 'Mixed Berries' => 8, 'Butter Blocks' => 10,
];

mt_srand(2025); // repeatable "random" numbers
$today = now()->startOfDay();
$rows = [];

foreach ($monthlyUsage as $item => $base) {
    for ($monthsAgo = 18; $monthsAgo >= 1; $monthsAgo--) {
        $date = $today->copy()->startOfMonth()->subMonthsNoOverflow($monthsAgo)->addDays(14);
        $trend = 1 + 0.012 * (18 - $monthsAgo);                            // about +1% a month
        $season = 1 + 0.18 * cos(2 * M_PI * ($date->month - 12) / 12);     // peak in December
        $noise = 0.88 + mt_rand(0, 2400) / 10000;                          // ±12%
        $used = round($base * $trend * $season * $noise, $base >= 100 ? 0 : 2);
        $daysAgo = (int) $date->diffInDays($today);

        $rows[] = ['item' => $item, 'change' => $used, 'reason' => 'Monthly delivery', 'by' => 'Daniel', 'days_ago' => $daysAgo, 'months_ago' => $monthsAgo, 'minutes' => 600];
        $rows[] = ['item' => $item, 'change' => -$used, 'reason' => 'Used in service (month total)', 'by' => 'Daniel', 'days_ago' => $daysAgo, 'months_ago' => $monthsAgo, 'minutes' => 1080];
    }
}

return $rows;
