<?php

namespace App\Http\Requests\Doctor;

use Illuminate\Foundation\Http\FormRequest;

class SignatureRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['signature' => ['required', 'image', 'mimes:png,jpg,jpeg', 'max:1024', 'dimensions:min_width=100,min_height=30,max_width=3000,max_height=3000']];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'signature.dimensions' => 'The picture must be between 100 × 30 and 3000 × 3000 pixels.',
            'signature.max'        => 'The picture must be 1 MB or smaller.',
        ];
    }
}
