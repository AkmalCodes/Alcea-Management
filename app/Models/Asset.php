<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Equipment the café owns (espresso machine, chiller, oven...). Life cycle:
 * active -> damaged (damage report) -> disposal_pending (disposal raised) -> disposed.
 */
class Asset extends Model
{
    public const TYPES = ['equipment' => 'Equipment', 'appliance' => 'Appliance', 'furniture' => 'Furniture', 'electronics' => 'Electronics'];
    public const STATUSES = ['active' => 'Active', 'damaged' => 'Damaged', 'disposal_pending' => 'Disposal pending', 'disposed' => 'Disposed'];
    public const DISPOSAL_METHODS = ['sell' => 'Sell', 'donate' => 'Donate', 'scrap' => 'Scrap', 'trade_in' => 'Trade in'];

    protected $fillable = ['tag', 'name', 'type', 'station', 'purchase_date', 'cost', 'supplier', 'notes', 'status', 'disposal'];

    protected function casts(): array
    {
        return [
            'purchase_date' => 'date:Y-m-d',
            'cost' => 'float',
            'disposal' => 'array',
        ];
    }

    public function requests(): HasMany
    {
        return $this->hasMany(WorkflowRequest::class, 'subject_id')->where('subject_type', 'asset')->latest('id');
    }
}
