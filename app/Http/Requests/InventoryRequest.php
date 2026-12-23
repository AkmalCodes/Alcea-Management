<?php

namespace App\Http\Requests;

use App\Models\Inventory;
use App\Support\Permissions;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validation shared by "add item" and "edit item" (it used to be copied in both methods).
 */
class InventoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Adding or editing an item is a request: the role needs "stock.request".
        return (bool) $this->user()?->hasPermission('stock.request');
    }

    protected function prepareForValidation(): void
    {
        // The category tabs and old seed data used "Dry" / "Frozen"; the table only accepts lowercase.
        if ($this->filled('category')) {
            $this->merge(['category' => strtolower(trim($this->input('category')))]);
        }
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'category' => ['required', Rule::in(Inventory::CATEGORIES)],
            // The station decides whose manager verifies this item's requests.
            'station' => ['required', Rule::in(array_keys(Permissions::stations()))],
            'description' => ['nullable', 'string', 'max:1000'],
            // Only for a new item: an existing item's stock changes through stock in / out / count.
            'quantity' => [Rule::requiredIf($this->route('inventory') === null), 'nullable', 'numeric', 'min:0', 'max:999999'],
            'unit' => ['required', 'string', 'max:50'],
            'unit_cost' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'reorder_level' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'storage_location' => ['nullable', 'string', 'max:255'],
            'expiration_date' => ['nullable', 'date'],
            'supplier_name' => ['nullable', 'string', 'max:255'],
            'supplier_contact' => ['nullable', 'string', 'max:255'],
            'image' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp,gif', 'max:2048'],
            'remove_image' => ['nullable', 'boolean'],
        ];
    }
}
