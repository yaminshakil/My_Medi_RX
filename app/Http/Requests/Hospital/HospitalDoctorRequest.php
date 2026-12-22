<?php

namespace App\Http\Requests\Hospital;

use App\Models\Doctor;
use App\Rules\BmdcNumber;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class HospitalDoctorRequest extends FormRequest
{
    /**
     * Which hospital the user may act on is decided by the controller.
     */
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['registration_no' => BmdcNumber::normalize($this->input('registration_no'))]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $isAdding = $this->isMethod('post');
        // A doctor who already has an account keeps their own name, email and qualifications.
        $isNew = $isAdding && ! Doctor::query()->where('registration_no', $this->input('registration_no'))->exists();

        return [
            'hospital_id'               => ['nullable', 'integer'],
            'registration_no'           => [Rule::requiredIf($isAdding), 'nullable', 'string', new BmdcNumber],
            'name'                      => [$isNew || ! $isAdding ? 'required' : 'nullable', 'string', 'max:255'],
            'email'                     => $isNew ? ['required', 'email', 'max:255', 'unique:users,email'] : ['nullable'],
            'phone'                     => ['nullable', 'string', 'max:20'],
            'gender'                    => ['nullable', 'in:male,female,other'],
            'qualification'             => [$isNew ? 'required' : 'nullable', 'string', 'max:255'],
            'specialization'            => [$isNew ? 'required' : 'nullable', 'string', 'max:255'],
            'designation'               => ['nullable', 'string', 'max:255'],
            'department_id'             => ['nullable', 'integer'],
            'room_number'               => ['nullable', 'string', 'max:50'],
            'extension_number'          => ['nullable', 'string', 'max:50'],
            'fee'                       => ['required', 'numeric', 'between:0,999999'],
            'followup_fee'              => ['nullable', 'numeric', 'between:0,999999'],
            'schedules'                 => ['present', 'array', 'max:21'],
            'schedules.*.day'           => ['required', 'in:0,1,2,3,4,5,6'],
            'schedules.*.start_time'    => ['required', 'date_format:H:i'],
            'schedules.*.end_time'      => ['required', 'date_format:H:i', 'after:schedules.*.start_time'],
            'schedules.*.slot_duration' => ['required', 'integer', 'between:5,120'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            foreach (collect($this->input('schedules'))->groupBy('day') as $sessions) {
                $sessions = $sessions->sortBy('start_time')->values();

                foreach ($sessions->skip(1) as $index => $session) {
                    if ($session['start_time'] < $sessions[$index - 1]['end_time']) {
                        $validator->errors()->add('schedules', 'Two sessions on the same day overlap. Please change the times.');

                        return;
                    }
                }
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'registration_no.required'    => 'Enter the doctor\'s BMDC registration number.',
            'name.required'               => 'Enter the doctor\'s full name.',
            'email.required'              => 'Enter the doctor\'s email address. The invitation goes there.',
            'email.unique'                => 'An account with this email address already exists. Check the BMDC number, or use another email address.',
            'qualification.required'      => 'Enter the qualifications, for example MBBS, FCPS.',
            'specialization.required'     => 'Enter the specialization, for example Cardiology.',
            'fee.required'                => 'Enter the consultation fee. Use 0 if it is free.',
            'schedules.*.day.*'           => 'Choose a day.',
            'schedules.*.start_time.*'    => 'Choose a start time.',
            'schedules.*.end_time.after'  => 'The end time must be later than the start time.',
            'schedules.*.end_time.*'      => 'Choose an end time.',
            'schedules.*.slot_duration.*' => 'Minutes per patient must be between 5 and 120.',
        ];
    }
}
