<?php

namespace App\Http\Requests\Eprescription;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class VitalUpdateeRequest extends FormRequest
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
            'patient_id'        => 'required|exists:patients,id,deleted_at,NULL',
            'blood_pressure'    => 'nullable|string',
            'heart_rate'        => 'nullable|integer',
            'temperature'       => 'nullable|numeric',
            'respiratory_rate'  => 'nullable|integer',
            'oxygen_saturation' => 'nullable|integer',
            'weight'            => 'nullable|numeric',
            'height'            => 'nullable|numeric',
            'bmi'               => 'nullable|numeric',
            'notes'             => 'nullable|string',
        ];
    }
}
