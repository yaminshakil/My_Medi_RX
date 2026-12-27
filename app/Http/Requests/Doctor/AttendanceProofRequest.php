<?php

namespace App\Http\Requests\Doctor;

use Illuminate\Foundation\Http\FormRequest;

/** Where the doctor is when checking in or out. */
class AttendanceProofRequest extends FormRequest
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
            'hospital_id' => [$this->isMethod('post') ? 'required' : 'nullable', 'integer'],
            'latitude'    => ['required', 'numeric', 'between:-90,90'],
            'longitude'   => ['required', 'numeric', 'between:-180,180'],
            'accuracy'    => ['required', 'numeric', 'min:0'],
        ];
    }

    /**
     * @return array{latitude: float, longitude: float, accuracy: float}
     */
    public function place(): array
    {
        return ['latitude' => $this->float('latitude'), 'longitude' => $this->float('longitude'), 'accuracy' => $this->float('accuracy')];
    }
}
