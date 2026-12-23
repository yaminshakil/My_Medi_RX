<?php

namespace App\Http\Requests\Doctor;

use App\Models\Doctor;
use App\Rules\BmdcNumber;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

/**
 * What the four doctor forms share: the BMDC number check and the wording of
 * their error messages.
 */
trait ValidatesDoctorDetails
{
    /**
     * The doctor being edited, or null when a new one is being created.
     */
    abstract protected function editedDoctor(): ?Doctor;

    protected function prepareForValidation(): void
    {
        if ($this->has('registration_no')) {
            $this->merge(['registration_no' => BmdcNumber::normalize($this->input('registration_no'))]);
        }
    }

    /**
     * A number saved before the format was checked stays valid until it is
     * changed, so that an older profile can still be updated.
     *
     * @return list<string|ValidationRule|Unique>
     */
    protected function registrationNumberRules(): array
    {
        $doctor = $this->editedDoctor();
        $rules = ['nullable', 'string', 'max:255'];

        if ($doctor?->registration_no !== null && $this->input('registration_no') === BmdcNumber::normalize($doctor->registration_no)) {
            return $rules;
        }

        return [
            ...$rules,
            new BmdcNumber,
            Rule::unique('doctors', 'registration_no')->withoutTrashed()->ignore($doctor?->id),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required'                => 'Please enter the full name.',
            'email.required'               => 'Please enter an email address.',
            'email.email'                  => 'Please enter a valid email address, for example name@example.com.',
            'email.unique'                 => 'An account with this email address already exists. Please use another one.',
            'password.required'            => 'Please create a password.',
            'password_confirmation.*'      => 'The passwords do not match. Please enter the same password in both fields.',
            'profile_image.image'          => 'Please choose a picture in JPG, PNG or WebP format.',
            'profile_image.mimes'          => 'Please choose a picture in JPG, PNG or WebP format.',
            'profile_image.max'            => 'This picture is too large. Please choose one smaller than :max KB.',
            'phone.required'               => 'Please enter a phone number.',
            'phone.max'                    => 'Please enter a phone number of no more than :max characters.',
            'gender.required'              => 'Please select a gender.',
            'gender.in'                    => 'Please select one of the listed options.',
            'dob.date'                     => 'Please enter a valid date of birth.',
            'specialization.required'      => 'Please enter the specialization, for example Cardiology.',
            'working_institute.required'   => 'Please enter the working institute, for example the name of the hospital or clinic.',
            'designation.required'         => 'Please enter the designation, for example Consultant.',
            'qualification.required'       => 'Please enter the qualifications, for example MBBS, FCPS.',
            'registration_no.unique'       => 'This BMDC registration number is already registered to another doctor. Please check the number and try again.',
            'experience_years.integer'     => 'Please enter the years of experience as a whole number.',
            'experience_years.min'         => 'Years of experience cannot be less than 0.',
            'social.facebook.url'          => 'Please enter the full Facebook link, starting with https://.',
            'social.linkedin.url'          => 'Please enter the full LinkedIn link, starting with https://.',
            'social.twitter.url'           => 'Please enter the full Twitter link, starting with https://.',
            'specialization_ids.required'  => 'Please select at least one specialty.',
            'specialization_ids.array'     => 'Please select the specialties from the list.',
            'specialization_ids.*.integer' => 'Please select the specialties from the list.',
            'specialization_ids.*.exists'  => 'One of the selected specialties is no longer available. Please select again.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'registration_no'  => 'BMDC registration number',
            'dob'              => 'date of birth',
            'experience_years' => 'years of experience',
        ];
    }
}
