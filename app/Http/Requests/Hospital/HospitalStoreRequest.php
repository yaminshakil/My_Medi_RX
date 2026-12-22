<?php

namespace App\Http\Requests\Hospital;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class HospitalStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'hospital_name' => [
                'required',
                'string',
                'max:255',
            ],

            'hospital_type_id' => [
                'required',
                'exists:hospital_types,id',
            ],

            'email' => [
                'nullable',
                'email',
                'max:255',
            ],

            'hospital_email' => ['nullable', 'email', 'max:255'],

            'mobile_number' => [
                'required',
                'string',
                'max:30',
            ],

            'emergency_contact' => [
                'nullable',
                'string',
                'max:30',
            ],

            'phone_number' => [
                'nullable',
                'string',
                'max:30',
            ],

            'contact_person_name' => [
                'nullable',
                'string',
                'max:255',
            ],

            'contact_person_mobile' => [
                'nullable',
                'string',
                'max:30',
            ],

            'address' => [
                'required',
                'string',
                'max:500',
            ],

            'registration_no' => [
                'nullable',
                'string',
                'max:255',
            ],

            'service_time' => [
                'nullable',
                'string',
                'max:255',
            ],

            'organization_notice' => [
                'nullable',
                'string',
                'max:255',
            ],

            'latitude' => [
                // Patients, doctors' attendance and blood donors are matched by this position.
                Rule::requiredIf(! $this->is('api/*')),
                'nullable',
                'numeric',
                'between:-90,90',
            ],

            'longitude' => [
                // Patients, doctors' attendance and blood donors are matched by this position.
                Rule::requiredIf(! $this->is('api/*')),
                'nullable',
                'numeric',
                'between:-180,180',
            ],

            'thana_id' => [
                'nullable',
                'exists:thanas,id',
            ],

            'district_id' => [
                'nullable',
                'exists:districts,id',
            ],

            'division_id' => [
                'nullable',
                'exists:divisions,id',
            ],

            'hospital_logo' => [
                'sometimes',
                'nullable',
                Rule::when($this->hasFile('hospital_logo'), ['image', 'max:2048']),
            ],
            'banner_url' => [
                'sometimes',
                'nullable',
                Rule::when($this->hasFile('banner_url'), ['image', 'max:5120']),
            ],
            'hospital_url' => [
                'nullable',
                'url',
                'max:255',
            ],

            'hospital_description' => [
                'nullable',
                'string',
            ],

            'sort_order' => [
                'nullable',
                'integer',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'hospital_name.required'    => 'Enter the hospital name.',
            'hospital_type_id.required' => 'Choose the type of hospital.',
            'mobile_number.required'    => 'Enter a contact number.',
            'address.required'          => 'Enter the address.',
            'latitude.required'         => 'Set the hospital on the map: use your current location or enter the latitude.',
            'longitude.required'        => 'Set the hospital on the map: use your current location or enter the longitude.',
            'hospital_url.url'          => 'Enter the full website address, starting with https://.',
        ];
    }
}
