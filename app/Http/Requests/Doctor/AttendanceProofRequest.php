<?php

namespace App\Http\Requests\Doctor;

use App\Services\Security\PasskeyService;
use Illuminate\Foundation\Http\FormRequest;

/** Where the doctor is, and the phone's answer that it is really them. */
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
            // The phone app has no session, so it names the challenge it answers.
            'challenge_id' => [$this->is('api/*') ? 'required' : 'nullable', 'string', 'max:100'],
            'latitude'     => ['required', 'numeric', 'between:-90,90'],
            'longitude'    => ['required', 'numeric', 'between:-180,180'],
            'accuracy'     => ['required', 'numeric', 'min:0'],
            'device'       => ['required', 'array'],
            ...collect(PasskeyService::ANSWER_RULES)->mapWithKeys(fn (array $rules, string $field): array => ["device.{$field}" => $rules])->all(),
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
