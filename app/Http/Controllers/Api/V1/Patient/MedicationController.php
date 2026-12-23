<?php

namespace App\Http\Controllers\Api\V1\Patient;

use App\Http\Controllers\Controller;
use App\Models\Patient;
use App\Models\PatientMedication;
use App\Services\Patients\MedicationLogGenerator;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class MedicationController extends Controller
{
    private function patient(Request $request): Patient
    {
        return Patient::where(
            'user_id',
            $request->user()->id
        )->firstOrFail();
    }

    public function index(Request $request)
    {
        $medications = $this->patient($request)
            ->medications()
            ->with('schedules')
            ->when(
                $request->filled('status'),
                fn ($q) => $q->where(
                    'status',
                    $request->string('status')->toString()
                )
            )
            ->latest()
            ->paginate(min(max($request->integer('per_page', 15), 1), 100));

        return response()->json($medications);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'medicine_name' => ['required', 'string', 'max:255'],
            'strength'      => ['nullable', 'string', 'max:100'],
            'dosage'        => ['nullable', 'string', 'max:100'],
            'dosage_unit'   => ['nullable', 'string', 'max:50'],
            'source'        => [
                'sometimes',
                Rule::in([
                    'doctor_prescription',
                    'qr_scan',
                    'ocr_scan',
                    'manual',
                ]),
            ],
            'prescription_medicine_id' => [
                'nullable',
                'integer',
                'exists:prescription_medicines,id',
            ],
            'start_date' => ['required', 'date'],
            'end_date'   => [
                'nullable', 'date', 'after_or_equal:start_date',
            ],
            'total_quantity'     => ['nullable', 'integer', 'min:0'],
            'remaining_quantity' => [
                'nullable', 'integer', 'min:0',
            ],
            'refill_threshold' => [
                'sometimes', 'integer', 'min:0',
            ],
            'instructions'            => ['nullable', 'string'],
            'schedules'               => ['sometimes', 'array', 'max:12'],
            'schedules.*.time'        => ['required', 'date_format:H:i', 'distinct'],
            'schedules.*.dose_amount' => ['required', 'numeric', 'gt:0', 'max:1000'],
            'days_of_week'            => ['nullable', 'array', 'min:1'],
            'days_of_week.*'          => ['integer', 'between:0,6'],
        ]);

        // Do not trust a client-supplied prescription medicine ID.
        if (! empty($data['prescription_medicine_id'])) {
            $prescription = $this->patient($request)
                ->prescriptionMedicines()
                ->where(
                    'prescription_medicines.id',
                    $data['prescription_medicine_id']
                )
                ->exists();

            abort_unless(
                $prescription,
                403,
                'Prescription medicine does not belong to this patient.'
            );
        }

        $data['source'] ??= 'manual';
        $data['status'] = 'active';

        $medication = DB::transaction(function () use ($request, $data): PatientMedication {
            if (isset($data['total_quantity'])) {
                $data['remaining_quantity'] ??= $data['total_quantity'];
            }

            $medication = $this->patient($request)
                ->medications()
                ->create(Arr::except($data, ['schedules', 'days_of_week']));

            foreach ($data['schedules'] ?? [] as $dose) {
                $schedule = $medication->schedules()->create([
                    'scheduled_time' => $dose['time'],
                    'dose_amount'    => $dose['dose_amount'],
                    'dose_unit'      => $data['dosage_unit'] ?? 'tablet',
                    'start_date'     => $data['start_date'],
                    'end_date'       => $data['end_date'] ?? null,
                    'days_of_week'   => $data['days_of_week'] ?? null,
                    'is_active'      => true,
                ]);
                app(MedicationLogGenerator::class)->generateUpcoming($schedule);
            }

            return $medication;
        });

        return response()->json([
            'message' => 'Medication created successfully.',
            'data'    => $medication->load('schedules'),
        ], 201);
    }

    public function show(Request $request, PatientMedication $medication)
    {
        $this->authorizeMedication($request, $medication);

        return response()->json([
            'data' => $medication->load('schedules', 'logs'),
        ]);
    }

    public function update(
        Request $request,
        PatientMedication $medication
    ) {
        $this->authorizeMedication($request, $medication);

        $data = $request->validate([
            'medicine_name'      => ['sometimes', 'required', 'string', 'max:255'],
            'strength'           => ['nullable', 'string', 'max:100'],
            'dosage'             => ['nullable', 'string', 'max:100'],
            'dosage_unit'        => ['nullable', 'string', 'max:50'],
            'start_date'         => ['sometimes', 'required', 'date'],
            'end_date'           => ['nullable', 'date', 'after_or_equal:'.($request->input('start_date') ?: $medication->start_date->toDateString())],
            'total_quantity'     => ['nullable', 'integer', 'min:0'],
            'remaining_quantity' => ['nullable', 'integer', 'min:0'],
            'refill_threshold'   => ['sometimes', 'integer', 'min:0'],
            'instructions'       => ['nullable', 'string'],
            'status'             => [
                'sometimes',
                Rule::in(['active', 'paused', 'completed', 'discontinued']),
            ],
        ]);

        $oldEnd = $medication->end_date;

        // A finished medicine that is continued needs its doses and reminders again.
        if ($medication->status === 'completed' && ! isset($data['status']) && array_key_exists('end_date', $data)
            && ($data['end_date'] === null || today()->lte($data['end_date']))) {
            $data['status'] = 'active';
        }

        $medication->update($data);

        if ($oldEnd && $medication->wasChanged('end_date')) {
            // Times that ran until the old last day follow the new one.
            $medication->schedules()->whereDate('end_date', '>=', $oldEnd->copy()->subDay())->update(['end_date' => $medication->end_date]);
        }

        $this->refreshDoses($medication);

        return response()->json([
            'message' => 'Medication updated successfully.',
            'data'    => $medication->fresh(),
        ]);
    }

    public function destroy(
        Request $request,
        PatientMedication $medication
    ) {
        $this->authorizeMedication($request, $medication);

        // Keep historical medication logs for reporting.
        $medication->update(['status' => 'discontinued']);
        $this->refreshDoses($medication);

        return response()->json([
            'message' => 'Medication discontinued successfully.',
        ]);
    }

    public function dashboard(Request $request)
    {
        $patient = Patient::where(
            'user_id',
            $request->user()->id
        )->firstOrFail();

        $today = now()->toDateString();

        $patient->medicationLogs()->overdue()->update(['status' => 'missed']);

        $logs = $patient->medicationLogs()
            ->with(['medication', 'schedule'])
            ->whereDate('scheduled_at', $today)
            ->orderBy('scheduled_at')
            ->get();

        return response()->json([
            'success' => true,
            'data'    => [
                'medications' => $patient->medications()
                    ->where('status', 'active')
                    ->get(),

                'today' => $logs,

                'summary' => [
                    'total' => $logs->count(),
                    'taken' => $logs->where(
                        'status',
                        'taken'
                    )->count(),
                    'missed' => $logs->where(
                        'status',
                        'missed'
                    )->count(),
                    'upcoming' => $logs->where(
                        'status',
                        'upcoming'
                    )->count(),
                    'snoozed' => $logs->where(
                        'status',
                        'snoozed'
                    )->count(),
                ],
            ],
        ]);
    }

    /**
     * Pausing, stopping or resuming a medicine, or moving its end date, changes the doses to come.
     */
    private function refreshDoses(PatientMedication $medication): void
    {
        if (! $medication->wasChanged(['status', 'end_date'])) {
            return;
        }

        foreach ($medication->schedules()->get() as $schedule) {
            app(MedicationLogGenerator::class)->refresh($schedule);
        }
    }

    private function authorizeMedication(
        Request $request,
        PatientMedication $medication
    ): void {
        abort_unless(
            $medication->patient_id === $this->patient($request)->id,
            404,
            'Medication not found.'
        );
    }
}
