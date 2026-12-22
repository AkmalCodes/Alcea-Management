<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line in an item's stock history.
 * action_type is one of the values the table allows: added, adjusted, removed.
 */
class InventoryAction extends Model
{
    use HasFactory;

    protected $table = 'inventory_actions';

    protected $fillable = [
        'action_type',
        'inventory_id',
        'performed_by',
        'quantity_changed',
        'reason_for_action',
    ];

    protected function casts(): array
    {
        return [
            'quantity_changed' => 'float',
        ];
    }

    public function inventory(): BelongsTo
    {
        // withTrashed: the history still shows the name of an item that was deleted later.
        return $this->belongsTo(Inventory::class, 'inventory_id')->withTrashed();
    }
}
