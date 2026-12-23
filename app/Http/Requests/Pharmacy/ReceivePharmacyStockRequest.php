<?php

namespace App\Http\Requests\Pharmacy;

use App\Models\PharmacyInventoryItem;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReceivePharmacyStockRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $item = $this->route('inventoryItem');

        return $user->hasRole('Admin')
            || ($user->hasRole('Pharmacy') && $item instanceof PharmacyInventoryItem && $item->pharmacy_id === $user->pharmacy?->id);
    }

    /**
     * @return array<string, array<int, ValidationRule|string>>
     */
    public function rules(): array
    {
        return [
            'quantity'     => ['required', 'integer', 'min:1', 'max:10000000'],
            'batch_number' => ['required', 'string', 'max:100'],
            'expiry_date'  => ['required', 'date', 'after:today'],
            'supplier_id'  => ['nullable', 'integer', Rule::exists('pharmacy_suppliers', 'id')->withoutTrashed()
                ->where('pharmacy_id', $this->route('inventoryItem')?->pharmacy_id)],
            'invoice_number' => ['nullable', 'string', 'max:100'],
            'unit_cost'      => ['nullable', 'numeric', 'min:0', 'max:99999999.99', 'decimal:0,2'],
            'note'           => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'batch_number.required' => 'Enter the batch number printed on the pack.',
            'expiry_date.required'  => 'Enter the expiry date printed on the pack.',
            'expiry_date.after'     => 'This stock has already expired, so it cannot be received.',
        ];
    }
}
