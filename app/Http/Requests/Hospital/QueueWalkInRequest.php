<?php

namespace App\Http\Requests\Hospital;

use App\Models\QueueToken;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class QueueWalkInRequest extends FormRequest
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
            'hospital_id' => ['nullable', 'integer'],
            'chamber_id'  => ['required', 'integer', 'exists:doctor_chambers,id,deleted_at,NULL'],
            // The uuid cannot be guessed, so only a patient found by the search can be added.
            'patient_id' => ['required', 'uuid', 'exists:patients,uuid,deleted_at,NULL'],
            'priority'   => ['nullable', 'in:'.QueueToken::PRIORITY_NORMAL.','.QueueToken::PRIORITY_URGENT],
            'notes'      => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'chamber_id.required' => 'Choose the doctor the patient will see.',
            'patient_id.required' => 'Find and choose the patient first.',
            'patient_id.exists'   => 'That patient no longer exists.',
            'priority.in'         => 'Priority must be normal or urgent.',
            'notes.max'           => 'Keep the note under 255 characters.',
        ];
    }
}
