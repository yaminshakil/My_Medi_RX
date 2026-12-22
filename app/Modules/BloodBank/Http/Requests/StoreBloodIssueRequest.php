<?php

namespace App\Modules\BloodBank\Http\Requests;

use App\Modules\BloodBank\Models\BloodBag;
use App\Modules\BloodBank\Models\EmergencyRequest;
use App\Modules\BloodBank\Models\Physician;
use App\Modules\BloodBank\Repositories\Contracts\PatientRepositoryInterface;
use App\Rules\VisibleRecord;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class StoreBloodIssueRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('manage-blood-bank');
    }

    public function rules(): array
    {
        return [
            'blood_bag_id' => ['required', 'integer', new VisibleRecord(BloodBag::class)],
            'patient_id'   => ['required', 'integer', function (string $attribute, mixed $value, Closure $fail): void {
                if (app(PatientRepositoryInterface::class)->find((int) $value) === null) {
                    $fail('Choose a patient who has visited this hospital.');
                }
            }],
            'physician_id'                  => ['required', 'integer', new VisibleRecord(Physician::class)],
            'indication'                    => ['required', 'string', 'max:1000'],
            'ward'                          => ['nullable', 'string', 'max:100'],
            'emergency_request_id'          => ['nullable', 'integer', new VisibleRecord(EmergencyRequest::class)],
            'compatibility_override_reason' => ['nullable', 'string', 'max:500'],
        ];
    }
}
