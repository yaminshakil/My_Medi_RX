<?php

namespace App\Http\Requests\Settings;

use App\Models\User;
use App\Services\Auth\LoginIdentity;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProfileUpdateRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if ($this->filled('mobile')) {
            $this->merge(['mobile' => LoginIdentity::mobile($this->string('mobile')->toString()) ?? $this->input('mobile')]);
        }
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['mobile.regex' => 'Enter an 11-digit mobile number, for example 01712345678.'];
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'first_name' => ['required', 'string', 'max:255'],
            'last_name'  => ['required', 'string', 'max:255'],

            'email' => [
                'required',
                'string',
                'lowercase',
                'email',
                'max:255',
                Rule::unique(User::class)->ignore($this->user()->id),
            ],
            'mobile' => [
                'nullable',
                'regex:/^01[3-9]\d{8}$/',
                // Older accounts may hold the same number with the country code.
                function (string $attribute, mixed $value, Closure $fail): void {
                    $taken = User::query()
                        ->whereKeyNot($this->user()->id)
                        ->whereIn('mobile', [$value, "88{$value}", "+88{$value}"])
                        ->exists();

                    if ($taken) {
                        $fail('Another account already uses this mobile number.');
                    }
                },
            ],
            'profile_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ];
    }
}
