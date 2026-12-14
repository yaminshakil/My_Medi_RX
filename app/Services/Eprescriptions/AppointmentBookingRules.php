<?php

namespace App\Services\Eprescriptions;

use App\Models\Appointment;
use App\Models\DoctorAvailability;
use App\Models\DoctorChamber;
use App\Models\DoctorLeave;
use App\Models\DoctorRoster;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Checks a booking before it is saved: the chamber is the doctor's, the doctor
 * is working at that time (hospital roster, weekly hours, approved leave) and
 * neither the doctor's slot nor the patient's day is already taken.
 */
class AppointmentBookingRules
{
    /** Statuses that no longer hold a slot. */
    public const FREED_STATUSES = ['cancelled', 'absent'];

    /**
     * @param  array<string, mixed>  $booking  doctor_id, patient_id, chamber_id, appointment_date and optional appointment_time
     *
     * @throws ValidationException
     */
    public function ensureBookable(array $booking, ?Appointment $ignore = null): void
    {
        $doctorId = (int) $booking['doctor_id'];
        $date = CarbonImmutable::parse($booking['appointment_date'])->startOfDay();
        $time = $this->normaliseTime($booking['appointment_time'] ?? null);

        $chamber = DoctorChamber::query()
            ->whereKey($booking['chamber_id'])
            ->where('doctor_id', $doctorId)
            ->first();

        if ($chamber === null) {
            $this->fail('chamber_id', 'This chamber does not belong to the selected doctor.');
        }

        $doctorName = $this->doctorName($doctorId);

        if ($chamber->hospital_id !== null) {
            $this->ensureNotOnLeave($chamber->hospital_id, $doctorId, $doctorName, $date, $time);
            $this->ensureScheduled($chamber->hospital_id, $doctorId, $doctorName, $date, $time);
        }

        $sameDay = Appointment::query()
            ->where('doctor_id', $doctorId)
            ->whereDate('appointment_date', $date->toDateString())
            ->whereNotIn('status', self::FREED_STATUSES)
            ->when($ignore, fn ($query) => $query->whereKeyNot($ignore->getKey()))
            ->get(['id', 'patient_id', 'appointment_time']);

        if ($sameDay->contains('patient_id', (int) $booking['patient_id'])) {
            $this->fail('patient_id', "This patient already has an appointment with {$doctorName} on {$date->format('j M Y')}.");
        }

        if ($time !== null && $sameDay->contains(fn (Appointment $other): bool => $other->appointment_time?->format('H:i') === $time)) {
            $this->fail('appointment_time', "{$doctorName} already has an appointment at {$time} on {$date->format('j M Y')}. Please choose another time.");
        }
    }

    /**
     * Whether a change to an existing appointment needs the rules checked again.
     *
     * @param  array<string, mixed>  $changes
     */
    public function needsRecheck(Appointment $appointment, array $changes): bool
    {
        if (in_array($changes['status'] ?? $appointment->status, self::FREED_STATUSES, true)) {
            return false;
        }

        return (int) ($changes['doctor_id'] ?? $appointment->doctor_id) !== (int) $appointment->doctor_id
            || (int) ($changes['patient_id'] ?? $appointment->patient_id) !== (int) $appointment->patient_id
            || (int) ($changes['chamber_id'] ?? $appointment->chamber_id) !== (int) $appointment->chamber_id
            || CarbonImmutable::parse($changes['appointment_date'] ?? $appointment->appointment_date)->toDateString() !== $appointment->appointment_date->toDateString()
            || $this->normaliseTime($changes['appointment_time'] ?? $appointment->appointment_time?->format('H:i')) !== $appointment->appointment_time?->format('H:i')
            || in_array($appointment->status, self::FREED_STATUSES, true);
    }

    private function ensureNotOnLeave(int $hospitalId, int $doctorId, string $doctorName, CarbonImmutable $date, ?string $time): void
    {
        $leaves = DoctorLeave::query()
            ->where('hospital_id', $hospitalId)
            ->where('doctor_id', $doctorId)
            ->where('status', 'approved')
            ->whereDate('start_date', '<=', $date->toDateString())
            ->whereDate('end_date', '>=', $date->toDateString())
            ->get();

        foreach ($leaves as $leave) {
            if ($leave->start_time === null) {
                $this->fail('appointment_date', "{$doctorName} is on leave on {$date->format('j M Y')}. Please choose another day.");
            }

            $from = substr($leave->start_time, 0, 5);
            $to = substr($leave->end_time, 0, 5);

            if ($time !== null && $time >= $from && $time < $to) {
                $this->fail('appointment_time', "{$doctorName} is on leave from {$from} to {$to} on {$date->format('j M Y')}. Please choose another time.");
            }
        }
    }

    /**
     * Hospitals that keep a schedule for the doctor (a roster or weekly hours)
     * only take bookings inside it. A roster for the day wins over weekly hours;
     * a day whose rostered shifts are all cancelled has no hours at all.
     */
    private function ensureScheduled(int $hospitalId, int $doctorId, string $doctorName, CarbonImmutable $date, ?string $time): void
    {
        $hasRoster = DoctorRoster::query()->where('hospital_id', $hospitalId)->where('doctor_id', $doctorId)->exists();
        $hasWeeklyHours = DoctorAvailability::query()->where('hospital_id', $hospitalId)->where('doctor_id', $doctorId)->exists();

        if (! $hasRoster && ! $hasWeeklyHours) {
            return;
        }

        $windows = $this->workingWindows($hospitalId, $doctorId, $date);

        if ($windows->isEmpty()) {
            $this->fail('appointment_date', "{$doctorName} is not scheduled at this hospital on {$date->format('l, j M Y')}. Please choose another day.");
        }

        if ($time === null) {
            return;
        }

        $fits = $windows->contains(fn (array $window): bool => $time >= $window['from'] && $time < $window['to']);

        if (! $fits) {
            $hours = $windows->map(fn (array $window): string => "{$window['from']}–{$window['to']}")->implode(', ');

            $this->fail('appointment_time', "{$doctorName} works {$hours} on {$date->format('j M Y')}. Please choose a time within those hours.");
        }
    }

    /**
     * @return Collection<int, array{from: string, to: string}>
     */
    private function workingWindows(int $hospitalId, int $doctorId, CarbonImmutable $date): Collection
    {
        $shifts = DoctorRoster::query()
            ->where('hospital_id', $hospitalId)
            ->where('doctor_id', $doctorId)
            ->whereDate('roster_date', $date->toDateString())
            ->get(['start_time', 'end_time', 'status']);

        $windows = $shifts->isNotEmpty()
            ? $shifts->where('status', '!=', 'cancelled')
            : DoctorAvailability::query()
                ->where('hospital_id', $hospitalId)
                ->where('doctor_id', $doctorId)
                ->where('day_of_week', $date->dayOfWeek)
                ->where('is_available', true)
                ->get(['start_time', 'end_time']);

        return $windows
            ->map(fn ($window): array => [
                'from' => substr($window->start_time, 0, 5),
                'to'   => substr($window->end_time, 0, 5),
            ])
            ->sortBy('from')
            ->values();
    }

    private function normaliseTime(mixed $time): ?string
    {
        if ($time === null || $time === '') {
            return null;
        }

        return CarbonImmutable::parse($time)->format('H:i');
    }

    private function doctorName(int $doctorId): string
    {
        $doctor = User::query()->find($doctorId, ['id', 'name', 'first_name', 'last_name']);

        if ($doctor === null) {
            return 'The doctor';
        }

        $fullName = trim($doctor->first_name.' '.$doctor->last_name);

        return $fullName !== '' ? $fullName : (string) $doctor->name;
    }

    /**
     * @throws ValidationException
     */
    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
