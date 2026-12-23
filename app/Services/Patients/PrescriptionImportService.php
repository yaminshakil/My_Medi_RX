<?php

namespace App\Services\Patients;

use App\Models\MedicineDuration;
use App\Models\Patient;
use App\Models\PatientMedication;
use App\Models\Prescription;
use App\Models\PrescriptionMedicine;
use App\Models\PrescriptionQrCode;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Adds a scanned prescription's medicines to the patient's own medication list.
 */
class PrescriptionImportService
{
    public function __construct(private MedicationLogGenerator $doses) {}

    /**
     * Accepts the token itself or the link printed in the QR code.
     */
    public function findByScan(string $scanned): ?Prescription
    {
        if (! preg_match('/[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}/i', $scanned, $match)) {
            return null;
        }

        $qr = PrescriptionQrCode::query()->where('token', strtolower($match[0]))->first();

        return $qr?->isValid() ? $qr->prescription : null;
    }

    /**
     * Scanning the same prescription again adds nothing.
     *
     * @return array{medications: Collection<int, PatientMedication>, added: int}
     */
    public function import(Prescription $prescription, Patient $patient): array
    {
        return DB::transaction(function () use ($prescription, $patient): array {
            $prescription = Prescription::query()->whereKey($prescription->id)->lockForUpdate()->firstOrFail();

            if ($prescription->status !== 'issued') {
                throw ValidationException::withMessages(['qr_token' => 'This prescription is no longer active.']);
            }

            $medicines = $prescription->medications()->with('medicine')->get();
            $imported = PatientMedication::withTrashed()
                ->whereIn('prescription_medicine_id', $medicines->pluck('id'))
                ->get();

            $this->ensureNotHeldBySomeoneElse($prescription, $patient, $imported);

            $own = $imported->where('patient_id', $patient->id);
            $missing = $medicines->whereNotIn('id', $own->pluck('prescription_medicine_id'));

            foreach ($missing as $medicine) {
                $this->addMedicine($prescription, $patient, $medicine);
            }

            return [
                'medications' => $patient->medications()
                    ->whereIn('prescription_medicine_id', $medicines->pluck('id'))
                    ->with('schedules')
                    ->get(),
                'added' => $missing->count(),
            ];
        });
    }

    /**
     * A prescription belongs to one patient account at a time. One written for a patient without
     * an account goes to the first account that scans it, until the patient it names has one.
     *
     * @param  Collection<int, PatientMedication>  $imported
     */
    private function ensureNotHeldBySomeoneElse(Prescription $prescription, Patient $patient, Collection $imported): void
    {
        $ownerId = $prescription->patient?->user_id;

        if ($ownerId !== null) {
            abort_unless((int) $ownerId === (int) $patient->user_id, 403, 'This prescription belongs to another patient account.');
            $this->takeBack($imported->where('patient_id', '!=', $patient->id));

            return;
        }

        abort_if(
            $imported->contains(fn (PatientMedication $medication): bool => (int) $medication->patient_id !== (int) $patient->id),
            409,
            'This prescription is already in use by another patient account.',
        );
    }

    /**
     * Ends the copy another account made before the prescription's own patient had an account.
     *
     * @param  Collection<int, PatientMedication>  $copies
     */
    private function takeBack(Collection $copies): void
    {
        foreach ($copies->whereNull('deleted_at') as $copy) {
            $copy->schedules()->update(['is_active' => false]);
            $copy->logs()->where('status', 'upcoming')->where('scheduled_at', '>', now())->delete();
            $copy->update(['status' => 'discontinued']);
            $copy->delete();
        }
    }

    private function addMedicine(Prescription $prescription, Patient $patient, PrescriptionMedicine $medicine): void
    {
        $start = $prescription->created_at->copy()->startOfDay();
        $days = $this->courseDays($medicine->duration);
        $end = $days ? $start->copy()->addDays($days - 1) : null;
        $isFinished = $end !== null && $end->lt(today());

        $medication = $patient->medications()->create([
            'prescription_medicine_id' => $medicine->id,
            'medicine_name'            => $medicine->medicine?->brand_name ?? 'Prescribed medicine',
            'strength'                 => $medicine->strength,
            'dosage'                   => $medicine->dosage,
            'source'                   => 'qr_scan',
            'start_date'               => $start->toDateString(),
            'end_date'                 => $end?->toDateString(),
            'instructions'             => collect([$medicine->meal_time, $medicine->advice])->filter()->implode('. ') ?: null,
            'status'                   => $isFinished ? 'completed' : 'active',
        ]);

        // Without a readable course length, automatic reminders could run past the end of treatment.
        if ($isFinished || ($days === null && ! DosagePlan::isOngoing($medicine->duration))) {
            return;
        }

        foreach (DosagePlan::doses($medicine->dosage) as $dose) {
            $schedule = $medication->schedules()->create([
                'scheduled_time' => $dose['time'],
                'dose_amount'    => $dose['amount'],
                'dose_unit'      => $this->doseUnit($medicine->type),
                'start_date'     => $start->toDateString(),
                'end_date'       => $end?->toDateString(),
                'is_active'      => true,
            ]);

            $this->doses->generateUpcoming($schedule);
        }
    }

    private function courseDays(?string $duration): ?int
    {
        return DosagePlan::days($duration)
            ?? (MedicineDuration::query()->where('name', $duration)->where('days', '>', 0)->value('days') ?: null);
    }

    private function doseUnit(?string $type): string
    {
        return match (true) {
            str_starts_with(strtolower((string) $type), 'tab') => 'tablet',
            str_starts_with(strtolower((string) $type), 'cap') => 'capsule',
            default                                            => 'dose',
        };
    }
}
