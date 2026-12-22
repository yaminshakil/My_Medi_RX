<?php

namespace App\Http\Controllers\Admin\Hospitals;

use App\Http\Controllers\Controller;
use App\Models\Prescription;
use App\Services\Hospitals\CurrentHospital;
use App\Services\Hospitals\PatientRecordService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Every prescription the hospital's doctors issued at the hospital, to read and print. */
class HospitalPrescriptionController extends Controller
{
    public function __invoke(Request $request, CurrentHospital $currentHospital, PatientRecordService $records): Response
    {
        $filters = $request->validate([
            'hospital_id' => ['nullable', 'integer'],
            'search'      => ['nullable', 'string', 'max:100'],
            'doctor_id'   => ['nullable', 'integer'],
            'from'        => ['nullable', 'date_format:Y-m-d'],
            'to'          => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $hospital = $currentHospital->fromRequest($request);

        return Inertia::render('Admin/Hospitals/Prescriptions/Index', [
            'hospital'      => $hospital?->only(['id', 'hospital_name']),
            'hospitals'     => $currentHospital->choices($request->user()),
            'filters'       => $filters,
            'doctors'       => $hospital ? $records->doctorOptions($hospital) : [],
            'prescriptions' => $hospital === null ? null : Prescription::query()
                ->whereIn('chamber_id', $hospital->chambers()->select('id'))
                ->whereHas('patient')
                ->when($filters['search'] ?? null, fn ($query, string $term) => $query->where(fn ($match) => $match
                    ->where('prescription_number', 'like', "%{$term}%")
                    ->orWhereHas('patient', fn ($patient) => $patient
                        ->where('name', 'like', "%{$term}%")
                        ->orWhere('phone', 'like', "%{$term}%"))))
                ->when($filters['doctor_id'] ?? null, fn ($query, int|string $doctor) => $query->where('doctor_id', $doctor))
                ->when($filters['from'] ?? null, fn ($query, string $day) => $query->whereDate('created_at', '>=', $day))
                ->when($filters['to'] ?? null, fn ($query, string $day) => $query->whereDate('created_at', '<=', $day))
                ->with(['patient:id,uuid,name,phone', 'doctor:id,name,first_name,last_name', 'medications.medicine:id,brand_name'])
                ->latest()
                ->paginate(20)
                ->withQueryString()
                ->through(fn (Prescription $prescription): array => [
                    ...$records->presentPrescription($prescription),
                    'patient' => $prescription->patient->only(['uuid', 'name', 'phone']),
                ]),
        ]);
    }
}
