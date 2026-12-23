<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Predicted usage of one item for one month (php artisan forecast:run). */
class Forecast extends Model
{
    public $timestamps = false;

    protected $fillable = ['inventory_id', 'period', 'quantity', 'method', 'generated_at'];

    protected function casts(): array
    {
        return ['quantity' => 'float', 'generated_at' => 'datetime'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Inventory::class, 'inventory_id');
    }
}
