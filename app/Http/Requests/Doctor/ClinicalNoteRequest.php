<?php

namespace App\Http\Requests\Doctor;

use Illuminate\Foundation\Http\FormRequest;

class ClinicalNoteRequest extends FormRequest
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
        return [
            'note'         => ['required', 'string', 'max:5000'],
            'is_flagged'   => ['nullable', 'boolean'],
            'follow_up_on' => ['nullable', 'date_format:Y-m-d'],
        ];
    }

    /**
     * @return array{note: string, is_flagged: bool, follow_up_on: string|null}
     */
    public function details(): array
    {
        return [
            'note'         => $this->validated('note'),
            'is_flagged'   => (bool) $this->validated('is_flagged'),
            'follow_up_on' => $this->validated('follow_up_on'),
        ];
    }
}
