<?php

namespace App\Http\Requests\Hospital;

use App\Models\DischargeSummary;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DischargeSummaryRequest extends FormRequest
{
    /**
     * Which hospital and patient the user may act on is decided by the controller.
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
            'hospital_id'                          => ['nullable', 'integer'],
            'lookup'                               => ['nullable', 'string', 'max:100'],
            'finalize'                             => ['boolean'],
            'doctor_id'                            => ['nullable', 'integer'],
            'department_id'                        => ['nullable', 'integer'],
            'ward_bed'                             => ['nullable', 'string', 'max:100'],
            'admission_date'                       => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'discharge_date'                       => ['required', 'date_format:Y-m-d', 'after_or_equal:admission_date', 'before_or_equal:today'],
            'admission_diagnosis'                  => ['nullable', 'string', 'max:2000'],
            'final_diagnosis'                      => ['required', 'string', 'max:2000'],
            'presenting_complaints'                => ['nullable', 'string', 'max:5000'],
            'hospital_course'                      => ['required', 'string', 'max:10000'],
            'procedures'                           => ['nullable', 'string', 'max:5000'],
            'investigations'                       => ['nullable', 'string', 'max:5000'],
            'condition_at_discharge'               => ['required', Rule::in(array_keys(DischargeSummary::CONDITIONS))],
            'discharge_medications'                => ['nullable', 'array', 'max:30'],
            'discharge_medications.*.name'         => ['nullable', 'string', 'max:150'],
            'discharge_medications.*.dose'         => ['nullable', 'string', 'max:100'],
            'discharge_medications.*.frequency'    => ['nullable', 'string', 'max:100'],
            'discharge_medications.*.duration'     => ['nullable', 'string', 'max:100'],
            'discharge_medications.*.instructions' => ['nullable', 'string', 'max:255'],
            'follow_up_instructions'               => ['nullable', 'string', 'max:5000'],
            'follow_up_date'                       => ['nullable', 'date_format:Y-m-d', 'after_or_equal:discharge_date'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'admission_date.required'         => 'Enter the admission date.',
            'admission_date.before_or_equal'  => 'The admission date cannot be in the future.',
            'discharge_date.required'         => 'Enter the discharge date.',
            'discharge_date.after_or_equal'   => 'The discharge date must be on or after the admission date.',
            'discharge_date.before_or_equal'  => 'The discharge date cannot be in the future.',
            'final_diagnosis.required'        => 'Enter the final diagnosis.',
            'hospital_course.required'        => 'Describe the course in hospital and treatment given.',
            'condition_at_discharge.required' => 'Choose the patient\'s condition at discharge.',
            'condition_at_discharge.in'       => 'Choose the patient\'s condition at discharge.',
            'discharge_medications.max'       => 'List at most 30 medicines.',
            'follow_up_date.after_or_equal'   => 'The follow-up date must be on or after the discharge date.',
        ];
    }

    /**
     * The summary fields only, without the page's own parameters.
     *
     * @return array<string, mixed>
     */
    public function summaryData(): array
    {
        return $this->safe()->except(['hospital_id', 'lookup', 'finalize']);
    }
}
