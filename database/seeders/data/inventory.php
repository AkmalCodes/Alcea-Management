<?php

/*
| Sample stock for a small café kitchen.
| Shared by InventoryTableSeeder (real database) and the demo:build command
| (static demo that runs in the browser), so both always show the same data.
|
| expires_in_days is relative to "today" so the dashboard always has
| something expiring soon, no matter when the seeder runs.
*/

return [
    ['name' => 'Arabica Beans (House Blend)', 'category' => 'dry', 'description' => 'Medium roast, used for all espresso drinks', 'quantity' => 12, 'unit' => 'kg', 'reorder_level' => 5, 'storage_location' => 'Dry store, shelf A', 'expires_in_days' => 120, 'supplier_name' => 'Bean Origin Trading', 'supplier_contact' => '03-1234 0001'],
    ['name' => 'Robusta Beans', 'category' => 'dry', 'description' => 'Dark roast for the kopi blend', 'quantity' => 3, 'unit' => 'kg', 'reorder_level' => 4, 'storage_location' => 'Dry store, shelf A', 'expires_in_days' => 90, 'supplier_name' => 'Bean Origin Trading', 'supplier_contact' => '03-1234 0001'],
    ['name' => 'Matcha Powder', 'category' => 'dry', 'description' => 'Ceremonial grade, keep sealed', 'quantity' => 0.8, 'unit' => 'kg', 'reorder_level' => 1, 'storage_location' => 'Bar, top drawer', 'expires_in_days' => 60, 'supplier_name' => 'Uji Leaf Supply', 'supplier_contact' => '03-1234 0002'],
    ['name' => 'Cocoa Powder', 'category' => 'dry', 'description' => 'For mochas and hot chocolate', 'quantity' => 2.5, 'unit' => 'kg', 'reorder_level' => 1, 'storage_location' => 'Bar, top drawer', 'expires_in_days' => 150, 'supplier_name' => 'Sweet Supplies Co.', 'supplier_contact' => '03-1234 0003'],
    ['name' => 'Brown Sugar', 'category' => 'dry', 'description' => 'Gula perang, for syrups and baking', 'quantity' => 6, 'unit' => 'kg', 'reorder_level' => 2, 'storage_location' => 'Dry store, shelf B', 'expires_in_days' => 300, 'supplier_name' => 'Sweet Supplies Co.', 'supplier_contact' => '03-1234 0003'],
    ['name' => 'All-purpose Flour', 'category' => 'dry', 'description' => 'For cookies and banana bread', 'quantity' => 20, 'unit' => 'kg', 'reorder_level' => 8, 'storage_location' => 'Dry store, shelf C', 'expires_in_days' => 180, 'supplier_name' => 'Mill & Co.', 'supplier_contact' => '03-1234 0004'],
    ['name' => 'Paper Cups 12oz', 'category' => 'dry', 'description' => 'Takeaway cups with sleeves', 'quantity' => 450, 'unit' => 'pcs', 'reorder_level' => 200, 'storage_location' => 'Back room', 'expires_in_days' => null, 'supplier_name' => 'PackRight', 'supplier_contact' => '03-1234 0005'],
    ['name' => 'Fresh Milk', 'category' => 'wet', 'description' => 'Full cream, 1 L bottles', 'quantity' => 18, 'unit' => 'liters', 'reorder_level' => 10, 'storage_location' => 'Bar chiller', 'expires_in_days' => 4, 'supplier_name' => 'Dairy Best', 'supplier_contact' => '03-1234 0006'],
    ['name' => 'Oat Milk', 'category' => 'wet', 'description' => 'Barista edition', 'quantity' => 4, 'unit' => 'liters', 'reorder_level' => 6, 'storage_location' => 'Bar chiller', 'expires_in_days' => 21, 'supplier_name' => 'Green Pour', 'supplier_contact' => '03-1234 0007'],
    ['name' => 'Whipping Cream', 'category' => 'wet', 'description' => '35% fat', 'quantity' => 3, 'unit' => 'liters', 'reorder_level' => 2, 'storage_location' => 'Kitchen chiller', 'expires_in_days' => 6, 'supplier_name' => 'Dairy Best', 'supplier_contact' => '03-1234 0006'],
    ['name' => 'Caramel Syrup', 'category' => 'wet', 'description' => '750 ml bottles', 'quantity' => 5, 'unit' => 'bottles', 'reorder_level' => 2, 'storage_location' => 'Bar, syrup rack', 'expires_in_days' => 200, 'supplier_name' => 'Sweet Supplies Co.', 'supplier_contact' => '03-1234 0003'],
    ['name' => 'Vanilla Syrup', 'category' => 'wet', 'description' => '750 ml bottles', 'quantity' => 1, 'unit' => 'bottles', 'reorder_level' => 2, 'storage_location' => 'Bar, syrup rack', 'expires_in_days' => 200, 'supplier_name' => 'Sweet Supplies Co.', 'supplier_contact' => '03-1234 0003'],
    ['name' => 'Eggs', 'category' => 'wet', 'description' => 'Grade A, trays of 30', 'quantity' => 60, 'unit' => 'pcs', 'reorder_level' => 30, 'storage_location' => 'Kitchen chiller', 'expires_in_days' => 12, 'supplier_name' => 'Ladang Telur Sdn Bhd', 'supplier_contact' => '03-1234 0008'],
    ['name' => 'Croissant Dough', 'category' => 'frozen', 'description' => 'Pre-shaped, bake from frozen', 'quantity' => 40, 'unit' => 'pcs', 'reorder_level' => 24, 'storage_location' => 'Freezer 1', 'expires_in_days' => 45, 'supplier_name' => 'Le Petit Bakery Supply', 'supplier_contact' => '03-1234 0009'],
    ['name' => 'Chicken Breast', 'category' => 'frozen', 'description' => 'Boneless, for sandwiches', 'quantity' => 6, 'unit' => 'kg', 'reorder_level' => 5, 'storage_location' => 'Freezer 2', 'expires_in_days' => 30, 'supplier_name' => 'ABC Poultry', 'supplier_contact' => '03-1234 0010'],
    ['name' => 'Mixed Berries', 'category' => 'frozen', 'description' => 'For smoothies and toppings', 'quantity' => 2, 'unit' => 'kg', 'reorder_level' => 3, 'storage_location' => 'Freezer 1', 'expires_in_days' => 75, 'supplier_name' => 'Fruit Hub', 'supplier_contact' => '03-1234 0011'],
    ['name' => 'Butter Blocks', 'category' => 'frozen', 'description' => 'Unsalted, 250 g blocks', 'quantity' => 5, 'unit' => 'kg', 'reorder_level' => 3, 'storage_location' => 'Freezer 2', 'expires_in_days' => 100, 'supplier_name' => 'Dairy Best', 'supplier_contact' => '03-1234 0006'],
];
