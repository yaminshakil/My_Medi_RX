<?php

namespace App\Services\Patients;

use App\Models\MedicationLog;
use App\Models\PatientMedication;
use Illuminate\Support\Facades\DB;

/**
 * Records what a patient did with a dose, from the app, the website or a notification button.
 */
class MedicationDoseService
{
    private const OPEN = ['upcoming', 'snoozed'];

    /**
     * False when the dose was already taken; aborts when it can no longer be taken.
     */
    public function take(MedicationLog $log): bool
    {
        return DB::transaction(function () use ($log): bool {
            // Locked so that two taps cannot deduct the stock twice.
            $locked = MedicationLog::query()->whereKey($log->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === 'taken') {
                return false;
            }

            abort_unless($this->isOpen($locked), 422, 'This dose can no longer be marked as taken.');

            $locked->update([
                'status'        => 'taken',
                'taken_at'      => now(),
                'snoozed_until' => null,
            ]);

            $this->deductFromStock($locked);

            return true;
        });
    }

    public function snooze(MedicationLog $log, int $minutes): void
    {
        $log->update([
            'status'        => 'snoozed',
            'snoozed_until' => now()->addMinutes($minutes),
            'reminded_at'   => null,
        ]);
    }

    public function isOpen(MedicationLog $log): bool
    {
        return in_array($log->status, self::OPEN, true);
    }

    /**
     * Stock is counted in whole units, so two half tablets use up one.
     */
    private function deductFromStock(MedicationLog $log): void
    {
        $medication = PatientMedication::query()->whereKey($log->patient_medication_id)->lockForUpdate()->first();

        if ($medication?->remaining_quantity === null) {
            return;
        }

        $takenAfter = (float) MedicationLog::query()
            ->join('medication_schedules', 'medication_schedules.id', '=', 'medication_logs.medication_schedule_id')
            ->where('medication_logs.patient_medication_id', $medication->id)
            ->where('medication_logs.status', 'taken')
            ->sum('medication_schedules.dose_amount');
        $takenBefore = $takenAfter - (float) ($log->schedule?->dose_amount ?? 0);
        $used = (int) (floor(round($takenAfter, 3)) - floor(round($takenBefore, 3)));

        $medication->update(['remaining_quantity' => max(0, $medication->remaining_quantity - $used)]);
    }
}
