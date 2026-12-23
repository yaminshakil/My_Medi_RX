<?php

namespace App\Http\Requests\Hospital;

use App\Models\QueueToken;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class QueueCheckInRequest extends FormRequest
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
            'hospital_id'    => ['nullable', 'integer'],
            'appointment_id' => ['required', 'integer', 'exists:appointments,id,deleted_at,NULL'],
            'priority'       => ['nullable', 'in:'.QueueToken::PRIORITY_NORMAL.','.QueueToken::PRIORITY_URGENT],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'appointment_id.required' => 'Choose the appointment to check in.',
            'appointment_id.exists'   => 'That appointment no longer exists.',
            'priority.in'             => 'Priority must be normal or urgent.',
        ];
    }
}
