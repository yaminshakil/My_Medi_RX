<?php

namespace App\Http\Requests\Hospital;

use Illuminate\Foundation\Http\FormRequest;

class DoctorRosterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage doctor rosters') ?? false;
    }

    public function rules(): array
    {
        return [
            'hospital_id'   => ['required', 'integer', 'exists:hospitals,id,deleted_at,NULL'],
            'department_id' => ['required', 'integer', 'exists:departments,id,deleted_at,NULL'],
            'doctor_id'     => ['required', 'integer', 'exists:users,id,deleted_at,NULL'],
            'shift_id'      => ['nullable', 'integer', 'exists:doctor_shifts,id,deleted_at,NULL'],
            'roster_date'   => ['required', 'date'],
            'start_time'    => ['required', 'date_format:H:i'],
            'end_time'      => ['required', 'date_format:H:i', 'different:start_time'],
            'room_label'    => ['nullable', 'string', 'max:100'],
            'status'        => ['required', 'in:scheduled,completed,cancelled'],
            'notes'         => ['nullable', 'string', 'max:2000'],
        ];
    }
}
