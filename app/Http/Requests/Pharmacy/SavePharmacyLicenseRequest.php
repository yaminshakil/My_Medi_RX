<?php

namespace App\Http\Requests\Pharmacy;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SavePharmacyLicenseRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Without a pharmacy in the address, the record is saved to the signed-in pharmacy.
        return $this->user()->hasRole('Admin')
            || ($this->route('pharmacy') === null && $this->user()->hasRole('Pharmacy') && $this->user()->pharmacy !== null);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'license_number' => ['required', 'string', 'max:255'],
            'license_type'   => ['required', 'string', 'max:255'],
            'issued_date'    => ['nullable', 'date'],
            'expiry_date'    => ['nullable', 'date', 'after_or_equal:issued_date'],
            'document'       => [
                Rule::requiredIf($this->route('license') === null),
                'nullable',
                'file',
                'mimes:pdf,jpg,jpeg,png',
                'max:10240',
            ],
        ];
    }
}
