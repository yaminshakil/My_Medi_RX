<?php

namespace App\Http\Requests\Admin;

use App\Models\PharmacyInventoryItem;
use App\Services\PharmacyInventoryAdminService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AdjustPharmacyInventoryStockRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $inventoryItem = $this->route('inventoryItem');

        return $user?->hasRole('Admin')
            || ($user?->hasRole('Pharmacy')
                && $inventoryItem instanceof PharmacyInventoryItem
                && $inventoryItem->pharmacy_id === $user->pharmacy?->id);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'direction' => ['required', Rule::in(['increase', 'decrease'])],
            'quantity'  => ['required', 'integer', 'min:1', 'max:10000000'],
            'reason'    => ['nullable', Rule::in(PharmacyInventoryAdminService::REASONS[$this->input('direction') === 'increase' ? 'increase' : 'decrease'])],
            'batch_id'  => ['nullable', 'integer', Rule::exists('pharmacy_stock_batches', 'id')
                ->where('pharmacy_inventory_item_id', $this->route('inventoryItem')?->id)],
            'supplier_id' => ['nullable', 'integer', Rule::exists('pharmacy_suppliers', 'id')->withoutTrashed()
                ->where('pharmacy_id', $this->route('inventoryItem')?->pharmacy_id)],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }
}
