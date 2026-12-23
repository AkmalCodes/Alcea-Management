<?php

namespace Database\Seeders;

use App\Models\Inventory;
use App\Models\InventoryAction;
use Illuminate\Database\Seeder;

class InventoryTableSeeder extends Seeder
{
    /**
     * Seed the sample café stock, 18 months of monthly usage (for the forecast) and a week of stock movements.
     */
    public function run(): void
    {
        $items = require __DIR__.'/data/inventory.php';
        $actions = array_merge(require __DIR__.'/data/history.php', require __DIR__.'/data/actions.php');

        foreach ($items as $row) {
            $daysToExpiry = $row['expires_in_days'];
            unset($row['expires_in_days']);
            $row['expiration_date'] = $daysToExpiry === null ? null : now()->addDays($daysToExpiry)->toDateString();

            $item = Inventory::create($row);

            // Opening stock = current quantity minus every later movement, so the history adds up.
            $itemMovements = array_filter($actions, fn ($action) => $action['item'] === $row['name']);
            $netChange = array_sum(array_column($itemMovements, 'change'));

            $this->log($item, 'added', $row['quantity'] - $netChange, 'Opening stock count', 'Daniel', now()->startOfMonth()->subMonthsNoOverflow(19));
        }

        foreach ($actions as $action) {
            $item = Inventory::where('name', $action['item'])->firstOrFail();
            $when = isset($action['minutes'])
                ? now()->startOfDay()->subDays($action['days_ago'])->addMinutes($action['minutes'])
                : now()->subDays($action['days_ago'])->subMinutes(30 * (1 + $action['days_ago']));
            $this->log($item, 'adjusted', $action['change'], $action['reason'], $action['by'], $when);
        }
    }

    private function log(Inventory $item, string $type, float $change, string $reason, string $by, $when): void
    {
        $action = new InventoryAction([
            'inventory_id' => $item->id,
            'action_type' => $type,
            'quantity_changed' => $change,
            'reason_for_action' => $reason,
            'performed_by' => $by,
        ]);
        $action->created_at = $when;
        $action->updated_at = $when;
        $action->save();
    }
}
