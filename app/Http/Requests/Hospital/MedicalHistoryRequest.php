<?php

namespace App\Http\Requests\Hospital;

use App\Enums\MedicalHistoryCategory;
use App\Models\PatientMedicalHistory;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MedicalHistoryRequest extends FormRequest
{
    /**
     * Access to the patient is checked in the controller.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'category'   => ['required', Rule::enum(MedicalHistoryCategory::class)],
            'title'      => ['required', 'string', 'max:150'],
            'status'     => ['required', Rule::in(array_keys(PatientMedicalHistory::STATUSES))],
            'severity'   => ['nullable', Rule::in(array_keys(PatientMedicalHistory::SEVERITIES))],
            'since_year' => ['nullable', 'integer', 'min:1900', 'max:'.now()->year],
            'notes'      => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'title'      => 'name',
            'since_year' => 'year it started',
        ];
    }
}
