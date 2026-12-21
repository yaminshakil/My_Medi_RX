<?php

namespace App\Services\Patients;

use App\Jobs\SendFirebasePushNotification;
use App\Models\MedicationLog;
use App\Models\Patient;
use App\Models\PatientMedication;
use App\Models\User;
use App\Models\VaccinationRecord;
use App\Notifications\PatientReminderNotification;
use Illuminate\Database\Eloquent\Builder;

class PatientReminderService
{
    /** A dose found later than this, for example after an outage, is no longer announced. */
    private const DOSE_REMINDER_WINDOW_MINUTES = 30;

    private const DAYS_BETWEEN_REFILL_REMINDERS = 3;

    private const VACCINE_REMINDER_DAYS_BEFORE = [7, 1, 0];

    public function sendDueDoses(): int
    {
        $window = [now()->subMinutes(self::DOSE_REMINDER_WINDOW_MINUTES), now()];
        $sent = 0;

        MedicationLog::query()
            ->whereNull('reminded_at')
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $due) => $due->where('status', 'upcoming')->whereBetween('scheduled_at', $window))
                ->orWhere(fn (Builder $due) => $due->where('status', 'snoozed')->whereBetween('snoozed_until', $window)))
            ->whereHas('medication', fn (Builder $query) => $query->where('status', 'active'))
            ->with(['medication', 'schedule', 'patient.user'])
            ->chunkById(200, function ($logs) use (&$sent): void {
                foreach ($logs as $log) {
                    // Claimed first, so overlapping runs cannot remind twice.
                    $claimed = MedicationLog::query()
                        ->whereKey($log->id)
                        ->whereNull('reminded_at')
                        ->update(['reminded_at' => now()]);

                    if ($claimed && $this->send($log->patient, 'medication_reminder', 'Time for your medicine', $this->doseMessage($log), [
                        'medication_log_id' => (string) $log->id,
                    ])) {
                        $sent++;
                    }
                }
            });

        return $sent;
    }

    public function sendRefills(): int
    {
        $sent = 0;

        PatientMedication::query()
            ->where('status', 'active')
            ->whereNotNull('remaining_quantity')
            ->whereColumn('remaining_quantity', '<=', 'refill_threshold')
            ->where(fn (Builder $query) => $query
                ->whereNull('refill_reminded_at')
                ->orWhereDate('refill_reminded_at', '<=', today()->subDays(self::DAYS_BETWEEN_REFILL_REMINDERS)))
            ->with('patient.user')
            ->chunkById(200, function ($medications) use (&$sent): void {
                foreach ($medications as $medication) {
                    $message = $medication->remaining_quantity > 0
                        ? "You have {$medication->remaining_quantity} left of {$medication->medicine_name}. Please refill it soon."
                        : "You have run out of {$medication->medicine_name}. Please refill it.";

                    $medication->update(['refill_reminded_at' => now()]);

                    if ($this->send($medication->patient, 'refill_reminder', 'Medicine running low', $message, [
                        'patient_medication_id' => (string) $medication->id,
                    ], email: true)) {
                        $sent++;
                    }
                }
            });

        return $sent;
    }

    public function sendVaccinations(): int
    {
        $sent = 0;

        foreach (self::VACCINE_REMINDER_DAYS_BEFORE as $daysBefore) {
            VaccinationRecord::query()
                ->where('status', 'scheduled')
                ->whereNull('administered_at')
                ->whereDate('scheduled_date', today()->addDays($daysBefore))
                ->where(fn (Builder $query) => $query
                    ->whereNull('reminded_at')
                    ->orWhereDate('reminded_at', '<', today()))
                ->with(['patient.user', 'vaccine'])
                ->chunkById(200, function ($records) use (&$sent, $daysBefore): void {
                    foreach ($records as $record) {
                        $when = match ($daysBefore) {
                            0       => 'today',
                            1       => 'tomorrow',
                            default => 'on '.$record->scheduled_date->format('j F Y'),
                        };

                        $record->forceFill(['reminded_at' => now()])->save();

                        if ($this->send($record->patient, 'vaccination_reminder', 'Vaccination due', "{$record->vaccine?->name} vaccine, dose {$record->dose_number}, is due {$when}.", [
                            'vaccination_record_id' => (string) $record->id,
                        ], email: true)) {
                            $sent++;
                        }
                    }
                });
        }

        return $sent;
    }

    private function doseMessage(MedicationLog $log): string
    {
        $medicine = trim("{$log->medication->medicine_name} {$log->medication->strength}");
        $dose = $log->schedule ? ' ('.(float) $log->schedule->dose_amount.' '.$log->schedule->dose_unit.')' : '';

        return "Take {$medicine}{$dose}.";
    }

    /**
     * @param  array<string, string>  $data
     */
    private function send(?Patient $patient, string $type, string $title, string $message, array $data, bool $email = false): bool
    {
        $user = $patient?->user;

        if (! $user instanceof User || $user->blockedMessage() !== null) {
            return false;
        }

        $user->notify(new PatientReminderNotification($type, $title, $message, $data, $email));

        foreach ($user->firebaseDeviceTokens()->pluck('id') as $deviceTokenId) {
            SendFirebasePushNotification::dispatch((int) $deviceTokenId, $title, $message, ['type' => $type, ...$data]);
        }

        return true;
    }
}
