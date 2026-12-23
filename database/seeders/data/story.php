<?php

/*
 * Sample workflow history, replayed through the real workflow engine so every screen has something to show:
 * approved, returned and fixed, rejected, cancelled, overdue, waiting for the owner, waiting for the inspector.
 *
 * Read by SampleWorkflowSeeder (Laravel) and by the browser demo (demo:build copies it into demo-data.js).
 * 'at' is [days ago, 'HH:MM'] or ['minutes' => N] for today. Steps are sorted by 'at' (stable), then run with the clock set to it.
 * 'key' names a request so later steps can act on it. 'as' is the sample login doing the step.
 * 'expect' is checked by both test suites, so the Laravel app and the demo must end in the same state.
 */
return [
    'steps' => [
        // Approved by the bar manager (under the approval limit, so no owner step).
        ['key' => 'milk_in', 'at' => [20, '09:10'], 'as' => 'barista@alcea.test', 'do' => 'adjust', 'item' => 'Fresh Milk', 'change' => 12, 'reason' => 'Weekly delivery'],
        ['key' => 'milk_in', 'at' => [20, '11:30'], 'as' => 'manager@alcea.test', 'do' => 'act', 'decision' => 'approve', 'remark' => 'Checked against the delivery note'],

        // Over the limit: verified by the manager, approved by the owner.
        ['key' => 'beans_in', 'at' => [16, '08:45'], 'as' => 'barista@alcea.test', 'do' => 'adjust', 'item' => 'Arabica Beans (House Blend)', 'change' => 6, 'reason' => 'Supplier delivery'],
        ['key' => 'beans_in', 'at' => [16, '10:00'], 'as' => 'manager@alcea.test', 'do' => 'act', 'decision' => 'approve', 'remark' => 'Six bags counted'],
        ['key' => 'beans_in', 'at' => [15, '09:20'], 'as' => 'owner@alcea.test', 'do' => 'act', 'decision' => 'approve', 'remark' => 'Fine, invoice paid'],

        ['key' => 'chicken_out', 'at' => [14, '15:00'], 'as' => 'chef@alcea.test', 'do' => 'adjust', 'item' => 'Chicken Breast', 'change' => -2, 'reason' => 'Spoiled, chiller door left open'],
        ['key' => 'chicken_out', 'at' => [14, '16:10'], 'as' => 'kitchen@alcea.test', 'do' => 'act', 'decision' => 'approve', 'remark' => 'Seen, binned'],

        // Returned for a wrong amount, fixed by the chef, then approved up to the owner.
        ['key' => 'berries_in', 'at' => [12, '09:00'], 'as' => 'chef@alcea.test', 'do' => 'adjust', 'item' => 'Mixed Berries', 'change' => 5, 'reason' => 'Market run'],
        ['key' => 'berries_in', 'at' => [12, '10:30'], 'as' => 'kitchen@alcea.test', 'do' => 'act', 'decision' => 'return', 'remark' => 'The receipt says 4 kg, please fix the amount'],
        ['key' => 'berries_in', 'at' => [11, '08:40'], 'as' => 'chef@alcea.test', 'do' => 'resubmit', 'amount' => 4, 'remark' => 'Fixed to 4 kg'],
        ['key' => 'berries_in', 'at' => [11, '09:15'], 'as' => 'kitchen@alcea.test', 'do' => 'act', 'decision' => 'approve', 'remark' => 'Matches the receipt now'],
        ['key' => 'berries_in', 'at' => [10, '09:00'], 'as' => 'owner@alcea.test', 'do' => 'act', 'decision' => 'approve', 'remark' => null],

        ['key' => 'syrup_out', 'at' => [9, '18:00'], 'as' => 'barista@alcea.test', 'do' => 'adjust', 'item' => 'Caramel Syrup', 'change' => -1, 'reason' => 'Used for the weekend promo'],
        ['key' => 'syrup_out', 'at' => [9, '18:30'], 'as' => 'manager@alcea.test', 'do' => 'act', 'decision' => 'reject', 'remark' => 'Promo use goes in the shift report, not here'],

        ['key' => 'flour_count', 'at' => [8, '17:00'], 'as' => 'chef@alcea.test', 'do' => 'count', 'item' => 'All-purpose Flour', 'counted' => 18, 'reason' => 'Monthly count'],
        ['key' => 'flour_count', 'at' => [8, '17:30'], 'as' => 'kitchen@alcea.test', 'do' => 'act', 'decision' => 'approve', 'remark' => null],

        // Damage reported by the barista, assessed as a repair by the bar manager.
        ['key' => 'grinder_damage', 'at' => [7, '10:00'], 'as' => 'barista@alcea.test', 'do' => 'damage', 'asset' => 'AST/0002/24', 'reason' => 'Burrs grinding unevenly, shots running fast'],
        ['key' => 'grinder_damage', 'at' => [6, '11:00'], 'as' => 'manager@alcea.test', 'do' => 'act', 'decision' => 'approve', 'fields' => ['outcome' => 'repair'], 'remark' => 'Burrs replaced by the supplier'],

        ['key' => 'vanilla_in', 'at' => [6, '14:00'], 'as' => 'barista@alcea.test', 'do' => 'adjust', 'item' => 'Vanilla Syrup', 'change' => 2, 'reason' => 'Restock'],
        ['key' => 'vanilla_in', 'at' => [6, '14:20'], 'as' => 'barista@alcea.test', 'do' => 'cancel', 'remark' => 'Raised twice by mistake'],

        // Disposal: inspected, approved by the owner, now overdue for the kitchen to record it.
        ['key' => 'blender_disposal', 'at' => [5, '09:00'], 'as' => 'kitchen@alcea.test', 'do' => 'dispose', 'asset' => 'AST/0005/24', 'method' => 'scrap', 'reason' => 'Motor burnt out, a repair costs more than a new blender'],
        ['key' => 'blender_disposal', 'at' => [4, '10:00'], 'as' => 'inspector@alcea.test', 'do' => 'act', 'decision' => 'approve', 'remark' => 'Inspected: motor beyond repair'],
        ['key' => 'blender_disposal', 'at' => [3, '09:30'], 'as' => 'owner@alcea.test', 'do' => 'act', 'decision' => 'approve', 'remark' => 'Approved, scrap it'],

        // Waiting too long: overdue at the bar and in the kitchen.
        ['key' => 'oat_in', 'at' => [4, '08:30'], 'as' => 'barista@alcea.test', 'do' => 'adjust', 'item' => 'Oat Milk', 'change' => 6, 'reason' => 'Delivery'],
        ['key' => 'butter_out', 'at' => [3, '15:40'], 'as' => 'chef@alcea.test', 'do' => 'adjust', 'item' => 'Butter Blocks', 'change' => -1, 'reason' => 'Staff training bake'],

        // Returned and still with the chef.
        ['key' => 'eggs_in', 'at' => [2, '08:00'], 'as' => 'chef@alcea.test', 'do' => 'adjust', 'item' => 'Eggs', 'change' => 90, 'reason' => 'Delivery'],
        ['key' => 'eggs_in', 'at' => [1, '09:30'], 'as' => 'kitchen@alcea.test', 'do' => 'act', 'decision' => 'return', 'remark' => 'The delivery note says 60 eggs'],

        // Verified, waiting for the owner (over the limit).
        ['key' => 'matcha_in', 'at' => [1, '09:00'], 'as' => 'barista@alcea.test', 'do' => 'adjust', 'item' => 'Matcha Powder', 'change' => 1, 'reason' => 'Supplier delivery'],
        ['key' => 'matcha_in', 'at' => [1, '13:00'], 'as' => 'manager@alcea.test', 'do' => 'act', 'decision' => 'approve', 'remark' => 'Matches the invoice'],

        // New today or yesterday: waiting for the bar manager and the inspector.
        ['key' => 'chiller_damage', 'at' => [1, '17:00'], 'as' => 'barista@alcea.test', 'do' => 'damage', 'asset' => 'AST/0003/24', 'reason' => 'Not holding temperature, reads 9°C'],
        ['key' => 'freezer_disposal', 'at' => ['minutes' => 150], 'as' => 'kitchen@alcea.test', 'do' => 'dispose', 'asset' => 'AST/0006/25', 'method' => 'sell', 'reason' => 'Replaced by a bigger freezer; a buyer is lined up'],
        ['key' => 'robusta_in', 'at' => ['minutes' => 40], 'as' => 'barista@alcea.test', 'do' => 'adjust', 'item' => 'Robusta Beans', 'change' => 4, 'reason' => 'Delivery'],
    ],

    // Where each request ends up (status, step) — checked by tests on both sides.
    'expect' => [
        'milk_in' => ['approved', null],
        'beans_in' => ['approved', null],
        'chicken_out' => ['approved', null],
        'berries_in' => ['approved', null],
        'syrup_out' => ['rejected', null],
        'flour_count' => ['approved', null],
        'grinder_damage' => ['approved', null],
        'vanilla_in' => ['cancelled', null],
        'blender_disposal' => ['pending', 'complete'],
        'oat_in' => ['pending', 'verify'],
        'butter_out' => ['pending', 'verify'],
        'eggs_in' => ['returned', null],
        'matcha_in' => ['pending', 'approve'],
        'chiller_damage' => ['pending', 'assess'],
        'freezer_disposal' => ['pending', 'inspect'],
        'robusta_in' => ['pending', 'verify'],
    ],

    // Open tasks per person when the story ends: [open, of which overdue].
    'open_tasks' => [
        'owner@alcea.test' => [7, 3],
        'manager@alcea.test' => [3, 1],
        'kitchen@alcea.test' => [2, 2],
        'chef@alcea.test' => [1, 0],
        'inspector@alcea.test' => [1, 0],
        'barista@alcea.test' => [0, 0],
    ],
];
