<?php

namespace App\Http\Controllers\Doctor;

use App\Http\Controllers\Controller;
use App\Models\Patient;
use App\Services\Auth\LoginIdentity;
use App\Services\Eprescriptions\AppointmentService;
use App\Services\Eprescriptions\PrescriptionService;
use App\Services\Patients\PatientActivationService;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Registers someone who is not in the system yet, while a prescription is being written for them.
 */
class NewPatientController extends Controller
{
    public function __invoke(Request $request, PatientActivationService $activation, PrescriptionService $prescriptions, AppointmentService $appointments): JsonResponse
    {
        $data = $request->validate([
            'name'  => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:20', function (string $attribute, mixed $value, Closure $fail): void {
                if (LoginIdentity::mobile(is_string($value) ? $value : null) === null) {
                    $fail('Enter an 11-digit mobile number, for example 01712345678.');
                }
            }],
            'gender'        => ['required', 'in:male,female,other'],
            'age'           => ['required_without:date_of_birth', 'nullable', 'integer', 'between:0,130'],
            'date_of_birth' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today', 'after:1890-01-01'],
            'email'         => ['nullable', 'email', 'max:255'],
            // A family may share one number, so the doctor can say this is a different person.
            'is_different' => ['nullable', 'boolean'],
        ], ['age.required_without' => 'Enter the age or the date of birth.']);

        if (! ($data['is_different'] ?? false)) {
            $same = Patient::query()->matching($data['phone'])->limit(5)->get(['id', 'name', 'patient_number', 'phone']);

            if ($same->isNotEmpty()) {
                return response()->json([
                    'message'  => 'This mobile number is already registered.',
                    'patients' => $same->map->only(['id', 'name', 'patient_number', 'phone']),
                ], 409);
            }
        }

        $patient = $activation->register($data);

        // The patient is here now, so the visit needs no separate booking.
        if ($request->user()->hasRole('Doctor') && $request->user()->chamber !== null) {
            $appointments->create($appointments->quickAppointment($patient->id));
        }

        return response()->json([
            'patient'    => $prescriptions->searchPatients(null, $patient->id)->first(),
            'invitation' => $activation->invitation($patient),
        ], 201);
    }
}
