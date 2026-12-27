<?php

namespace App\Services\Patients;

use App\Jobs\SendFirebasePushNotification;
use App\Models\MedicationLog;
use App\Models\Patient;
use App\Models\PatientMedication;
use App\Models\User;
use App\Models\VaccinationRecord;
use App\Notifications\PatientReminderNotification;
use App\Services\BanglaText;
use App\Services\WebPush\WebPushService;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\URL;

class PatientReminderService
{
    /** A dose found later than this, for example after an outage, is no longer announced. */
    private const DOSE_REMINDER_WINDOW_MINUTES = 30;

    private const DAYS_BETWEEN_REFILL_REMINDERS = 3;

    private const VACCINE_REMINDER_DAYS_BEFORE = [7, 1, 0];

    public function __construct(private readonly WebPushService $push) {}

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

                    if ($claimed && $this->send(
                        $log->patient,
                        'medication_reminder',
                        'dose_title',
                        fn (string $locale): string => $this->doseMessage($log, $locale),
                        ['medication_log_id' => (string) $log->id],
                        dose: $log,
                    )) {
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
            ->where(fn (Builder $query) => $query->whereNull('end_date')->orWhereDate('end_date', '>=', today()))
            ->where(fn (Builder $query) => $query
                ->whereNull('refill_reminded_at')
                ->orWhereDate('refill_reminded_at', '<=', today()->subDays(self::DAYS_BETWEEN_REFILL_REMINDERS)))
            ->with('patient.user')
            ->chunkById(200, function ($medications) use (&$sent): void {
                foreach ($medications as $medication) {
                    $message = fn (string $locale): string => __(
                        $medication->remaining_quantity > 0 ? 'reminders.refill_message' : 'reminders.refill_empty',
                        ['count' => $medication->remaining_quantity, 'medicine' => $medication->medicine_name],
                        $locale,
                    );

                    $medication->update(['refill_reminded_at' => now()]);

                    if ($this->send($medication->patient, 'refill_reminder', 'refill_title', $message, [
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
                ->with(['patient.user', 'vaccine', 'child'])
                ->chunkById(200, function ($records) use (&$sent, $daysBefore): void {
                    foreach ($records as $record) {
                        $message = fn (string $locale): string => __(
                            $record->child ? 'reminders.vaccine_for_child' : 'reminders.vaccine_message',
                            [
                                'vaccine' => $record->vaccine?->name,
                                'dose'    => $record->dose_number,
                                'name'    => $record->child?->name,
                                'when'    => match ($daysBefore) {
                                    0       => __('reminders.today', [], $locale),
                                    1       => __('reminders.tomorrow', [], $locale),
                                    default => __('reminders.on_date', ['date' => $locale === 'bn' ? BanglaText::fullDate($record->scheduled_date) : $record->scheduled_date->format(BanglaText::DATE)], $locale),
                                },
                            ],
                            $locale,
                        );

                        $record->forceFill(['reminded_at' => now()])->save();

                        if ($this->send($record->patient, 'vaccination_reminder', 'vaccine_title', $message, [
                            'vaccination_record_id' => (string) $record->id,
                        ], email: true)) {
                            $sent++;
                        }
                    }
                });
        }

        return $sent;
    }

    private function doseMessage(MedicationLog $log, string $locale): string
    {
        $medicine = trim("{$log->medication->medicine_name} {$log->medication->strength}");
        $dose = $log->schedule ? ' ('.(float) $log->schedule->dose_amount.' '.$log->schedule->dose_unit.')' : '';

        return __('reminders.dose_message', ['medicine' => $medicine.$dose], $locale);
    }

    /**
     * @param  Closure(string): string  $message  Writes the message in the patient's language
     * @param  array<string, string>  $data
     */
    private function send(?Patient $patient, string $type, string $title, Closure $message, array $data, bool $email = false, ?MedicationLog $dose = null): bool
    {
        $user = $patient?->user;

        if (! $user instanceof User || $user->blockedMessage() !== null) {
            return false;
        }

        $locale = $user->locale ?? config('app.locale');
        $title = __("reminders.{$title}", [], $locale);
        $message = $message($locale);

        $user->notify(new PatientReminderNotification($type, $title, $message, $data, $email));

        foreach ($user->firebaseDeviceTokens()->pluck('id') as $deviceTokenId) {
            SendFirebasePushNotification::dispatch((int) $deviceTokenId, $title, $message, ['type' => $type, ...$data]);
        }

        $this->push->notify($user, [
            'title'   => $title,
            'body'    => $message,
            'tag'     => $type.'-'.implode('-', $data),
            'url'     => route($type === 'vaccination_reminder' ? 'patient.care.vaccinations' : 'patient.care.medicines', absolute: false),
            'actions' => $dose ? $this->doseActions($dose, $locale) : [],
        ]);

        return true;
    }

    /**
     * Buttons for the lock screen. The links stop working once the dose counts as missed.
     *
     * @return list<array{action: string, title: string, url: string}>
     */
    private function doseActions(MedicationLog $dose, string $locale): array
    {
        return array_map(fn (string $action): array => [
            'action' => $action,
            'title'  => __("reminders.{$action}", [], $locale),
            'url'    => URL::temporarySignedRoute(
                'medication-doses.respond',
                now()->addMinutes(MedicationLog::MINUTES_UNTIL_MISSED),
                ['log' => $dose->id, 'action' => $action],
                absolute: false,
            ),
        ], ['taken', 'snooze']);
    }
}
