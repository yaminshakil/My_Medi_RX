<?php

namespace App\Services\Eprescriptions;

use App\Models\Appointment;
use App\Models\DoctorAvailability;
use App\Models\DoctorChamber;
use App\Models\DoctorLeave;
use App\Models\DoctorRoster;
use App\Models\User;
use App\Services\Hospitals\ShiftTimes;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Checks a booking before it is saved: the chamber is the doctor's, the doctor
 * is working at that time (hospital roster, weekly hours, approved leave) and
 * neither the doctor's slot nor the patient's day is already taken.
 *
 * The same rules list the bookable slots of a day, so the booking form only
 * offers times the server will accept.
 */
class AppointmentBookingRules
{
    /** Statuses that no longer hold a slot. */
    public const FREED_STATUSES = ['cancelled', 'absent'];

    /** Slot length when a chamber does not set one. */
    public const DEFAULT_SLOT_MINUTES = 15;

    /**
     * @param  array<string, mixed>  $booking  doctor_id, patient_id, chamber_id, appointment_date and optional appointment_time
     *
     * @throws ValidationException
     */
    public function ensureBookable(array $booking, ?Appointment $ignore = null): void
    {
        $chamber = DoctorChamber::query()
            ->whereKey($booking['chamber_id'])
            ->where('doctor_id', (int) $booking['doctor_id'])
            ->first();

        if ($chamber === null) {
            $this->fail('chamber_id', 'This chamber does not belong to the selected doctor.');
        }

        $doctor = $chamber->doctor;
        $profile = $doctor?->doctor;
        // An approved hospital answers for the doctors it registered itself.
        $isUnchecked = $profile !== null && ! $profile->isApproved() && $profile->registered_by_hospital_id === null;

        if ($isUnchecked || $doctor?->blockedMessage() !== null) {
            $this->fail('doctor_id', 'This doctor cannot be booked right now.');
        }

        $day = $this->day($chamber, CarbonImmutable::parse($booking['appointment_date']), $ignore);
        $time = $this->normaliseTime($booking['appointment_time'] ?? null);

        $violation = $this->dayViolation($day)
            ?? ($time !== null ? $this->hoursViolation($day, $time) : null)
            ?? $this->patientViolation($day, (int) $booking['patient_id'])
            ?? ($time !== null ? $this->takenViolation($day, $time) : null);

        if ($violation !== null) {
            $this->fail($violation['field'], $violation['message']);
        }
    }

    /**
     * Every slot the chamber offers on a day, each marked available or with the
     * reason it cannot be booked. A day the doctor does not work comes back
     * closed, with the reason.
     *
     * @return array{closed: string|null, hours: string|null, slots: list<array{time: string, label: string, status: string, reason: string|null}>}
     */
    public function slotsFor(DoctorChamber $chamber, CarbonImmutable $date, ?Appointment $ignore = null, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $day = $this->day($chamber, $date, $ignore);

        if ($closed = $this->dayViolation($day)) {
            return ['closed' => $closed['message'], 'hours' => null, 'slots' => []];
        }

        $sessions = $this->chamberSessions($chamber, $day['date']);

        if ($sessions->isEmpty() && $day['windows'] !== null) {
            $sessions = $day['windows']->map(fn (array $window): array => [...$window, 'step' => self::DEFAULT_SLOT_MINUTES]);
        }

        if ($sessions->isEmpty()) {
            return [
                'closed' => "No consultation hours are set for this chamber on {$day['date']->format('l')}s.",
                'hours'  => null,
                'slots'  => [],
            ];
        }

        $slots = $sessions
            ->flatMap(fn (array $session): array => $this->times($session['from'], $session['to'], $session['step']))
            ->unique()
            ->sort()
            ->map(function (string $time) use ($day, $now): array {
                $violation = $day['date']->isSameDay($now) && $time <= $now->format('H:i')
                    ? ['code' => 'past', 'message' => 'This time has already passed.']
                    : ($this->hoursViolation($day, $time) ?? $this->takenViolation($day, $time));

                return [
                    'time'   => "{$time}:00",
                    'label'  => CarbonImmutable::createFromFormat('H:i', $time)->format('g:i A'),
                    'status' => $violation['code'] ?? 'available',
                    'reason' => $violation['message'] ?? null,
                ];
            })
            ->values()
            ->all();

        $hours = ($day['windows'] ?? $sessions)
            ->map(fn (array $window): string => "{$window['from']}–{$window['to']}")
            ->implode(', ');

        return ['closed' => null, 'hours' => $hours, 'slots' => $slots];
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

    /**
     * Everything the rules need to know about one doctor's day, loaded once.
     *
     * @return array{doctorName: string, date: CarbonImmutable, fullDayLeave: bool, partLeaves: Collection<int, array{from: string, to: string}>, windows: Collection<int, array{from: string, to: string}>|null, booked: Collection<int, array{patient_id: int, time: string|null}>}
     */
    private function day(DoctorChamber $chamber, CarbonImmutable $date, ?Appointment $ignore): array
    {
        $date = $date->startOfDay();
        $doctorId = (int) $chamber->doctor_id;

        $leaves = $chamber->hospital_id === null ? collect() : DoctorLeave::query()
            ->where('hospital_id', $chamber->hospital_id)
            ->where('doctor_id', $doctorId)
            ->where('status', 'approved')
            ->whereDate('start_date', '<=', $date->toDateString())
            ->whereDate('end_date', '>=', $date->toDateString())
            ->get(['start_time', 'end_time']);

        $booked = Appointment::query()
            ->where('doctor_id', $doctorId)
            ->whereDate('appointment_date', $date->toDateString())
            ->whereNotIn('status', self::FREED_STATUSES)
            ->when($ignore, fn ($query) => $query->whereKeyNot($ignore->getKey()))
            ->get(['id', 'patient_id', 'appointment_time'])
            ->map(fn (Appointment $appointment): array => [
                'patient_id' => (int) $appointment->patient_id,
                'time'       => $appointment->appointment_time?->format('H:i'),
            ]);

        return [
            'doctorName'   => $this->doctorName($doctorId),
            'date'         => $date,
            'ended'        => $chamber->ended_at !== null,
            'fullDayLeave' => $leaves->contains(fn (DoctorLeave $leave): bool => $leave->start_time === null),
            'partLeaves'   => $leaves
                ->filter(fn (DoctorLeave $leave): bool => $leave->start_time !== null)
                ->map(fn (DoctorLeave $leave): array => [
                    'from' => substr($leave->start_time, 0, 5),
                    'to'   => substr($leave->end_time, 0, 5),
                ])
                ->values(),
            'windows' => $chamber->hospital_id === null ? null : $this->workingWindows($chamber->hospital_id, $doctorId, $date),
            'booked'  => $booked,
        ];
    }

    /**
     * @param  array<string, mixed>  $day
     * @return array{field: string, code: string, message: string}|null
     */
    private function dayViolation(array $day): ?array
    {
        $date = $day['date'];

        if ($day['ended']) {
            return $this->violation('chamber_id', 'ended', "{$day['doctorName']} no longer sees patients at this hospital.");
        }

        if ($day['fullDayLeave']) {
            return $this->violation('appointment_date', 'leave', "{$day['doctorName']} is on leave on {$date->format('j M Y')}. Please choose another day.");
        }

        if ($day['windows'] !== null && $day['windows']->isEmpty()) {
            return $this->violation('appointment_date', 'off_duty', "{$day['doctorName']} is not scheduled at this hospital on {$date->format('l, j M Y')}. Please choose another day.");
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $day
     * @return array{field: string, code: string, message: string}|null
     */
    private function hoursViolation(array $day, string $time): ?array
    {
        $date = $day['date']->format('j M Y');

        foreach ($day['partLeaves'] as $leave) {
            if ($time >= $leave['from'] && $time < $leave['to']) {
                return $this->violation('appointment_time', 'leave', "{$day['doctorName']} is on leave from {$leave['from']} to {$leave['to']} on {$date}. Please choose another time.");
            }
        }

        if ($day['windows'] === null) {
            return null;
        }

        $fits = $day['windows']->contains(fn (array $window): bool => $time >= $window['from'] && $time < $window['to']);

        if ($fits) {
            return null;
        }

        $hours = $day['windows']->map(fn (array $window): string => "{$window['from']}–{$window['to']}")->implode(', ');

        return $this->violation('appointment_time', 'off_duty', "{$day['doctorName']} works {$hours} on {$date}. Please choose a time within those hours.");
    }

    /**
     * @param  array<string, mixed>  $day
     * @return array{field: string, code: string, message: string}|null
     */
    private function patientViolation(array $day, int $patientId): ?array
    {
        return $day['booked']->contains('patient_id', $patientId)
            ? $this->violation('patient_id', 'patient', "This patient already has an appointment with {$day['doctorName']} on {$day['date']->format('j M Y')}.")
            : null;
    }

    /**
     * @param  array<string, mixed>  $day
     * @return array{field: string, code: string, message: string}|null
     */
    private function takenViolation(array $day, string $time): ?array
    {
        return $day['booked']->contains('time', $time)
            ? $this->violation('appointment_time', 'booked', "{$day['doctorName']} already has an appointment at {$time} on {$day['date']->format('j M Y')}. Please choose another time.")
            : null;
    }

    /**
     * The doctor's working hours at a hospital on a day, or null when the
     * hospital keeps no schedule for them (then any time is allowed). A roster
     * for the day wins over weekly hours; a day whose rostered shifts are all
     * cancelled has no hours at all.
     *
     * @return Collection<int, array{from: string, to: string}>|null
     */
    private function workingWindows(int $hospitalId, int $doctorId, CarbonImmutable $date): ?Collection
    {
        $hasRoster = DoctorRoster::query()->where('hospital_id', $hospitalId)->where('doctor_id', $doctorId)->exists();
        $hasWeeklyHours = DoctorAvailability::query()->where('hospital_id', $hospitalId)->where('doctor_id', $doctorId)->exists();

        if (! $hasRoster && ! $hasWeeklyHours) {
            return null;
        }

        return $this->clipToDay(
            $this->shiftsOn($hospitalId, $doctorId, $date),
            $this->shiftsOn($hospitalId, $doctorId, $date->subDay()),
        );
    }

    /**
     * @return Collection<int, array{from: string, to: string}>
     */
    private function shiftsOn(int $hospitalId, int $doctorId, CarbonImmutable $date): Collection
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

        return $windows->map(fn ($window): array => [
            'from' => substr($window->start_time, 0, 5),
            'to'   => substr($window->end_time, 0, 5),
        ])->values();
    }

    /**
     * The hours that fall on one calendar day: a night shift stops at midnight, and
     * the one that began the evening before still runs in the morning.
     *
     * @param  Collection<int, array<string, mixed>>  $today
     * @param  Collection<int, array<string, mixed>>  $yesterday
     * @return Collection<int, array<string, mixed>>
     */
    private function clipToDay(Collection $today, Collection $yesterday): Collection
    {
        $isOvernight = fn (array $window): bool => ShiftTimes::isOvernight($window['from'], $window['to']);

        return $yesterday->filter($isOvernight)->map(fn (array $window): array => [...$window, 'from' => '00:00'])
            ->concat($today->map(fn (array $window): array => $isOvernight($window) ? [...$window, 'to' => '24:00'] : $window))
            ->reject(fn (array $window): bool => $window['from'] === $window['to'])
            ->sortBy('from')
            ->values();
    }

    /**
     * The chamber's own consultation sessions for the weekday.
     *
     * @return Collection<int, array{from: string, to: string, step: int}>
     */
    private function chamberSessions(DoctorChamber $chamber, CarbonImmutable $date): Collection
    {
        return $this->clipToDay($this->sessionsStartingOn($chamber, $date), $this->sessionsStartingOn($chamber, $date->subDay()));
    }

    /**
     * @return Collection<int, array{from: string, to: string, step: int}>
     */
    private function sessionsStartingOn(DoctorChamber $chamber, CarbonImmutable $date): Collection
    {
        return collect($chamber->schedules ?? [])
            ->filter(fn ($session): bool => is_array($session)
                && (string) ($session['day'] ?? '') === (string) $date->dayOfWeek
                && ! empty($session['start_time'])
                && ! empty($session['end_time']))
            ->map(fn (array $session): array => [
                'from' => substr($session['start_time'], 0, 5),
                'to'   => substr($session['end_time'], 0, 5),
                'step' => max(5, (int) ($session['slot_duration'] ?? 0) ?: self::DEFAULT_SLOT_MINUTES),
            ])
            ->values();
    }

    /**
     * When the doctor works at the chamber on a day: the duty roster or weekly
     * hours when the hospital keeps them, else the chamber's visiting hours.
     *
     * @return Collection<int, array{from: string, to: string}>
     */
    public function hoursOn(DoctorChamber $chamber, CarbonImmutable $date): Collection
    {
        $windows = $chamber->hospital_id === null ? null : $this->workingWindows($chamber->hospital_id, (int) $chamber->doctor_id, $date);

        return $windows ?? $this->chamberSessions($chamber, $date);
    }

    /**
     * Start times from `from` up to, but not including, `to`.
     *
     * @return list<string>
     */
    private function times(string $from, string $to, int $step): array
    {
        $times = [];
        $current = CarbonImmutable::createFromFormat('H:i', $from);
        $end = CarbonImmutable::createFromFormat('H:i', $to);

        while ($current->lessThan($end)) {
            $times[] = $current->format('H:i');
            $current = $current->addMinutes($step);
        }

        return $times;
    }

    /**
     * @return array{field: string, code: string, message: string}
     */
    private function violation(string $field, string $code, string $message): array
    {
        return ['field' => $field, 'code' => $code, 'message' => $message];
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
