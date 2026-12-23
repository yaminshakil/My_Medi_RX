<?php

namespace App\Http\Requests\Hospital;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Books an appointment (POST) or moves one to another time (PUT). */
class HospitalAppointmentRequest extends FormRequest
{
    /**
     * Which hospital the user may act on is decided by the controller.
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
            'hospital_id'      => ['nullable', 'integer'],
            'chamber_id'       => [Rule::requiredIf($this->isMethod('post')), 'integer'],
            'patient'          => [Rule::requiredIf($this->isMethod('post')), 'uuid', 'exists:patients,uuid,deleted_at,NULL'],
            'appointment_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'appointment_time' => ['required', 'date_format:H:i:s'],
            'notes'            => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'chamber_id.required'             => 'Choose a doctor.',
            'patient.*'                       => 'Find and choose the patient first.',
            'appointment_date.required'       => 'Choose a date.',
            'appointment_date.after_or_equal' => 'Choose today or a later date.',
            'appointment_time.*'              => 'Choose a free time.',
        ];
    }
}
