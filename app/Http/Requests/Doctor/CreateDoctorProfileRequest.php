<?php

namespace App\Http\Requests\Doctor;

use App\Models\Doctor;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class CreateDoctorProfileRequest extends FormRequest
{
    use ValidatesDoctorDetails;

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
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'profile_image'        => 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120',
            'phone'                => 'required|string|max:20',
            'gender'               => 'required|in:male,female,other',
            'dob'                  => 'nullable|date',
            'specialization'       => 'required|string|max:255',
            'working_institute'    => 'required|string|max:255',
            'designation'          => 'required|string|max:255',
            'qualification'        => 'required|string|max:255',
            'registration_no'      => $this->registrationNumberRules(),
            'experience_years'     => 'nullable|integer|min:0',
            'bio'                  => 'nullable|string',
            'specialization_ids'   => ['required', 'array'], // must be an array if present
            'specialization_ids.*' => ['integer', 'exists:medical_specialties,id,deleted_at,NULL'], // each item must exist
            'social'               => ['nullable', 'array'],
            'social.facebook'      => ['nullable', 'url'],
            'social.linkedin'      => ['nullable', 'url'],
            'social.twitter'       => ['nullable', 'url'],
            'active'               => ['boolean'],
        ];
    }

    protected function editedDoctor(): ?Doctor
    {
        return $this->user()?->doctor;
    }
}
