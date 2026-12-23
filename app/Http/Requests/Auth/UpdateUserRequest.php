<?php

namespace App\Http\Requests\Auth;

use App\Models\User;
use App\Rules\FreeMobile;
use App\Services\Admin\Staff;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UpdateUserRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('mobile')) {
            $this->merge(['mobile' => FreeMobile::clean($this->input('mobile'))]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name'                  => 'required|string|max:255',
            'email'                 => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique('users', 'email')->ignore($this->user->id)],
            'mobile'                => ['nullable', 'string', new FreeMobile($this->user->id)],
            'password'              => ['nullable', Password::defaults()],
            'password_confirmation' => ['required_with:password', 'same:password'],
            // Staff who are no administrators see no roles, and theirs are ignored.
            'roles' => [Rule::requiredIf(fn (): bool => Staff::isAdmin($this->user())), 'array'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required'           => 'Please enter the user\'s full name.',
            'email.required'          => 'Please enter an email address.',
            'email.lowercase'         => 'Please enter the email address in lowercase letters.',
            'email.email'             => 'Please enter a valid email address, for example name@example.com.',
            'email.unique'            => 'An account with this email address already exists. Please use another one.',
            'password.required'       => 'Please create a password.',
            'password_confirmation.*' => 'The passwords do not match. Please enter the same password in both fields.',
            'roles.required'          => 'Please select at least one role.',
        ];
    }
}
