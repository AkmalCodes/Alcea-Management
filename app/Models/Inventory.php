<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Inventory extends Model
{
    use HasFactory, SoftDeletes;

    public const CATEGORIES = ['dry', 'frozen', 'wet'];

    /** Items expiring within this many days count as "expiring soon". */
    public const EXPIRY_WARNING_DAYS = 7;

    protected $table = 'inventory';

    protected $fillable = [
        'name',
        'category',
        'station',
        'description',
        'quantity',
        'unit',
        'unit_cost',
        'reorder_level',
        'storage_location',
        'expiration_date',
        'supplier_name',
        'supplier_contact',
        'image',
    ];

    /** Extra fields every JSON response carries, so the screens never rebuild them. */
    protected $appends = ['image_url', 'is_low_stock', 'expires_soon'];

    protected function casts(): array
    {
        return [
            'quantity' => 'float',
            'reorder_level' => 'float',
            'unit_cost' => 'float',
            'expiration_date' => 'date:Y-m-d',
        ];
    }

    public function actions(): HasMany
    {
        return $this->hasMany(InventoryAction::class, 'inventory_id');
    }

    public function forecasts(): HasMany
    {
        return $this->hasMany(Forecast::class, 'inventory_id')->orderBy('period');
    }

    /** Requests about this item that are still waiting for someone. */
    public function openRequests(): HasMany
    {
        return $this->hasMany(WorkflowRequest::class, 'subject_id')
            ->where('subject_type', 'item')
            ->whereIn('status', WorkflowRequest::OPEN);
    }

    /**
     * Image to show: the uploaded one, or a drawing for the item's category.
     * Always starts with "/" so it works on every page (the old relative
     * "images/x.png" path broke on /inventory/5).
     */
    public function getImageUrlAttribute(): string
    {
        if ($this->image) {
            return '/'.ltrim($this->image, '/');
        }

        return '/img/items/'.($this->category ?: 'dry').'.svg';
    }

    /** At or below the reorder level means it is time to order more. */
    public function getIsLowStockAttribute(): bool
    {
        return $this->reorder_level > 0 && $this->quantity <= $this->reorder_level;
    }

    public function getExpiresSoonAttribute(): bool
    {
        return $this->expiration_date !== null
            && $this->expiration_date->lte(now()->addDays(self::EXPIRY_WARNING_DAYS)->endOfDay());
    }

    public function scopeLowStock(Builder $query): Builder
    {
        return $query->where('reorder_level', '>', 0)->whereColumn('quantity', '<=', 'reorder_level');
    }

    public function scopeExpiringSoon(Builder $query): Builder
    {
        return $query->whereNotNull('expiration_date')
            ->whereDate('expiration_date', '<=', now()->addDays(self::EXPIRY_WARNING_DAYS));
    }
}
