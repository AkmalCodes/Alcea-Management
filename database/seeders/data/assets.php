<?php

/*
| Sample café equipment. Tags look like old register request numbers (AST/0001/24).
| Shared by DatabaseSeeder and the demo:build command. Dates are relative to today.
*/
return [
    ['tag' => 'AST/0001/24', 'name' => 'Espresso Machine, 2 group', 'type' => 'equipment', 'station' => 'bar', 'bought_months_ago' => 30, 'cost' => 18500, 'supplier' => 'Brew Tech Sdn Bhd', 'notes' => 'Serviced every 6 months', 'status' => 'active'],
    ['tag' => 'AST/0002/24', 'name' => 'Coffee Grinder', 'type' => 'equipment', 'station' => 'bar', 'bought_months_ago' => 30, 'cost' => 3200, 'supplier' => 'Brew Tech Sdn Bhd', 'notes' => null, 'status' => 'active'],
    ['tag' => 'AST/0003/24', 'name' => 'Under-counter Chiller', 'type' => 'appliance', 'station' => 'bar', 'bought_months_ago' => 28, 'cost' => 2600, 'supplier' => 'CoolServe', 'notes' => null, 'status' => 'active'],
    ['tag' => 'AST/0004/24', 'name' => 'Convection Oven', 'type' => 'appliance', 'station' => 'kitchen', 'bought_months_ago' => 26, 'cost' => 6400, 'supplier' => 'Dapur Pro', 'notes' => 'Bakes croissants and cookies', 'status' => 'active'],
    ['tag' => 'AST/0005/24', 'name' => 'Commercial Blender', 'type' => 'appliance', 'station' => 'kitchen', 'bought_months_ago' => 24, 'cost' => 1350, 'supplier' => 'Dapur Pro', 'notes' => 'Jug cracked once, replaced', 'status' => 'damaged'],
    ['tag' => 'AST/0006/25', 'name' => 'Chest Freezer', 'type' => 'appliance', 'station' => 'kitchen', 'bought_months_ago' => 14, 'cost' => 2100, 'supplier' => 'CoolServe', 'notes' => null, 'status' => 'active'],
    ['tag' => 'AST/0007/25', 'name' => 'POS Tablet and Stand', 'type' => 'electronics', 'station' => 'store', 'bought_months_ago' => 12, 'cost' => 2400, 'supplier' => 'Kedai Gadget', 'notes' => 'Front counter', 'status' => 'active'],
    ['tag' => 'AST/0008/25', 'name' => 'Teak Dining Table (4 seats)', 'type' => 'furniture', 'station' => 'store', 'bought_months_ago' => 11, 'cost' => 950, 'supplier' => 'Kayu Jati Furniture', 'notes' => null, 'status' => 'active'],
];
