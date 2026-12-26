<?php

namespace App\Http\Requests\Patients;

use App\Models\Patient;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class CreatePatientProfileRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array|string>
     */
    public function rules(): array
    {
        return [
            'name'                           => 'required|string|max:255',
            'date_of_birth'                  => 'nullable|date',
            'age'                            => 'required|integer|min:0|max:150',
            'gender'                         => 'nullable|in:male,female,other',
            'phone'                          => 'required|string|max:20',
            'email'                          => 'nullable|email',
            'blood_group'                    => 'nullable|string',
            'city'                           => 'nullable|string',
            'address'                        => 'nullable|string',
            'marital_status'                 => 'nullable|string',
            'profile_image'                  => 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120',
            'emergency_contact_name'         => 'nullable|string|max:255',
            'emergency_contact_phone'        => 'nullable|string|max:20',
            'emergency_contact_relationship' => 'nullable|string|max:255',
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            $userId = auth()->id();

            // The record made with the account has no details yet, and this form fills them in.
            $isWaiting = Patient::query()->where('user_id', $userId)->where('age', '')->exists();

            if (! $isWaiting && Patient::withTrashed()->where('user_id', $userId)->exists()) {
                $validator->errors()->add('user_id', 'You already have a profile (even if deleted). Contact admin to restore it.');
            }
        });
    }
}
