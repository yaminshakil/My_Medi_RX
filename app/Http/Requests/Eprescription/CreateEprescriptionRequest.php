<?php

namespace App\Http\Requests\Eprescription;

use App\Models\Prescription;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

class CreateEprescriptionRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $prescription = $this->route('prescription');

        // Only the doctor who wrote a draft may finish it.
        return ! $this->isMethod('PUT') && ! $this->isMethod('PATCH')
            || (int) Prescription::query()->findOrFail($prescription)->doctor_id === (int) $this->user()->id;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'patient_id'                => 'required|exists:patients,id,deleted_at,NULL',
            'followup_date'             => 'required|date',
            'is_followup'               => 'nullable|boolean',
            'diagnosis'                 => 'nullable|string',
            'symptoms'                  => 'required|array',
            'symptoms.*.name'           => 'required|string',
            'medications'               => 'required|array|min:1',
            'medications.*.type'        => 'required|string',
            'medications.*.medicine_id' => 'required|exists:medicines,id,deleted_at,NULL',
            'medications.*.strength'    => 'required|string',
            'medications.*.dosage'      => 'required|string',
            'medications.*.frequency'   => 'nullable|string',
            'medications.*.duration'    => 'required|string',
            'medications.*.advice'      => 'nullable|string',
            'medications.*.meal_time'   => 'nullable|string',
            'vital_id'                  => ['nullable', Rule::exists('vitals', 'id')->withoutTrashed()->where('patient_id', $this->input('patient_id'))],
            'language'                  => 'nullable|in:en,bn',
            'instructions'              => 'nullable|string',
            'follow_up_advice'          => 'nullable|string',
            'status'                    => 'required|in:draft,issued,completed,cancelled',
            'onexaminations'            => 'nullable|array',
            'investigations'            => 'nullable|array',
            'appointment_id'            => [
                'required',
                // The visit must be this patient's, and with the doctor who is writing.
                Rule::exists('appointments', 'id')->withoutTrashed()
                    ->where('patient_id', $this->input('patient_id'))
                    ->when($this->user()->hasRole('Doctor'), fn (Exists $rule) => $rule->where('doctor_id', $this->user()->id)),
            ],
            // Nested gynae_history rules
            'gynae_history'                   => 'nullable|array',
            'gynae_history.marital_status'    => 'nullable|string|max:255',
            'gynae_history.marriage_duration' => 'nullable|string|max:255',
            'gynae_history.consanguinity'     => 'nullable|string|max:255',
            'gynae_history.menarche_age'      => 'nullable|string|max:10',
            'gynae_history.lmp'               => 'nullable|date',
            'gynae_history.cycle'             => 'nullable|string|max:255',
            'gynae_history.flow'              => 'nullable|string|max:255',
            'gynae_history.dysmenorrhea'      => 'nullable|boolean',
            'gynae_history.contraceptive_use' => 'nullable|boolean',
            'gynae_history.gravida'           => 'nullable|integer',
            'gynae_history.para'              => 'nullable|integer',
            'gynae_history.abortion'          => 'nullable|integer',
            'gynae_history.living_children'   => 'nullable|integer',
            'gynae_history.edd'               => 'nullable|date',
            'gynae_history.anc'               => 'nullable|string|max:100',
            'gynae_history.other_history'     => 'nullable|string|max:1000',
        ];
    }
}
