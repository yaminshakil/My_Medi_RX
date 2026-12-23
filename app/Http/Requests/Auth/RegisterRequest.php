<?php

namespace App\Http\Requests\Auth;

use App\Http\Controllers\Auth\RegisteredUserController;
use App\Rules\BmdcNumber;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'email'       => is_string($this->input('email')) ? strtolower(trim($this->input('email'))) : $this->input('email'),
            'bmdc_number' => BmdcNumber::normalize($this->input('bmdc_number')),
        ]);
    }

    public function rules(): array
    {
        return [
            'first_name' => [
                'required',
                'string',
                'max:255',
            ],

            'last_name' => [
                'required',
                'string',
                'max:255',
            ],

            'email' => [
                'required',
                'string',
                'lowercase',
                'email',
                'max:255',
                Rule::unique('users', 'email'),
            ],

            'password' => [
                'required',
                'confirmed',
                Password::defaults(),
            ],

            'registration_type' => [
                'required',
                'string',
                Rule::in(['Doctor', 'Patient', 'Hospital', 'Pharmacy']),
            ],

            'mobile' => [
                'required',
                'string',
                'max:255',
                Rule::unique('users', 'mobile'),
            ],

            'bmdc_number' => [
                'exclude_unless:registration_type,Doctor',
                'required',
                'string',
                new BmdcNumber,
                Rule::unique('doctors', 'registration_no')->withoutTrashed(),
            ],
        ];
    }

    /**
     * The same wording as the web sign-up form, plus the mobile number.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return RegisteredUserController::MESSAGES + [
            'password.confirmed' => 'The passwords do not match. Please enter the same password in both fields.',
            'mobile.required'    => 'Please enter your mobile number.',
            'mobile.unique'      => 'This mobile number is already registered. Please use another number or log in.',
        ];
    }

    public function attributes(): array
    {
        return [
            'first_name'        => 'first name',
            'last_name'         => 'last name',
            'registration_type' => 'registration type',
            'bmdc_number'       => 'BMDC number',
        ];
    }
}
