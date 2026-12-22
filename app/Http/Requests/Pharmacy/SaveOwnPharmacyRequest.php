<?php

namespace App\Http\Requests\Pharmacy;

use Illuminate\Foundation\Http\FormRequest;

class SaveOwnPharmacyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->hasRole('Pharmacy');
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'name'                   => ['required', 'string', 'max:255'],
            'phone'                  => ['required', 'string', 'max:30', 'regex:/^[0-9+\-\s()]{6,30}$/'],
            'email'                  => ['nullable', 'email', 'max:255'],
            'description'            => ['nullable', 'string', 'max:10000'],
            'logo'                   => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'expiry_alert_days'      => ['sometimes', 'integer', 'min:1', 'max:365'],
            'address'                => ['required', 'array:address_line_1,address_line_2,division,district,upazila,union,postal_code,latitude,longitude'],
            'address.address_line_1' => ['required', 'string', 'max:255'],
            'address.address_line_2' => ['nullable', 'string', 'max:255'],
            'address.division'       => ['nullable', 'string', 'max:255'],
            'address.district'       => ['required', 'string', 'max:255'],
            'address.upazila'        => ['nullable', 'string', 'max:255'],
            'address.union'          => ['nullable', 'string', 'max:255'],
            'address.postal_code'    => ['nullable', 'string', 'max:20'],
            'address.latitude'       => ['nullable', 'required_with:address.longitude', 'numeric', 'between:-90,90'],
            'address.longitude'      => ['nullable', 'required_with:address.latitude', 'numeric', 'between:-180,180'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required'                   => 'Enter the pharmacy’s name as written on the drug licence.',
            'phone.required'                  => 'Enter a phone number patients can call.',
            'phone.regex'                     => 'Enter a valid phone number, for example 01712345678.',
            'address.address_line_1.required' => 'Enter the house, road and area.',
            'address.district.required'       => 'Enter the district.',
        ];
    }
}
