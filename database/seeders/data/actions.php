<?php

/*
| Sample stock movements for the dashboard's "Recent activity" list.
| item = item name from data/inventory.php, change = quantity added (+) or used (-).
| The seeder works out each item's opening stock so the history adds up to
| the current quantity.
*/

return [
    ['item' => 'Fresh Milk', 'change' => -6, 'reason' => 'Morning service', 'by' => 'Aina', 'days_ago' => 0],
    ['item' => 'Arabica Beans (House Blend)', 'change' => -1.5, 'reason' => 'Morning service', 'by' => 'Aina', 'days_ago' => 0],
    ['item' => 'Croissant Dough', 'change' => 24, 'reason' => 'Weekly delivery', 'by' => 'Daniel', 'days_ago' => 1],
    ['item' => 'Oat Milk', 'change' => -4, 'reason' => 'Weekend rush', 'by' => 'Mei Ling', 'days_ago' => 1],
    ['item' => 'Vanilla Syrup', 'change' => -2, 'reason' => 'Bar refill', 'by' => 'Mei Ling', 'days_ago' => 2],
    ['item' => 'Mixed Berries', 'change' => -1, 'reason' => 'Wastage: freezer burn', 'by' => 'Daniel', 'days_ago' => 3],
    ['item' => 'Fresh Milk', 'change' => 12, 'reason' => 'Dairy delivery', 'by' => 'Daniel', 'days_ago' => 3],
    ['item' => 'Robusta Beans', 'change' => -2, 'reason' => 'Kopi batch', 'by' => 'Aina', 'days_ago' => 4],
    ['item' => 'Eggs', 'change' => 30, 'reason' => 'Delivery', 'by' => 'Daniel', 'days_ago' => 5],
    ['item' => 'Matcha Powder', 'change' => -0.4, 'reason' => 'Matcha latte promo', 'by' => 'Mei Ling', 'days_ago' => 6],
];
