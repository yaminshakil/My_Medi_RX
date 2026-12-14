<?php

namespace App\Services\Hospitals;

use App\Enums\QueueTokenStatus;
use App\Models\Appointment;
use App\Models\DoctorChamber;
use App\Models\Hospital;
use App\Models\Patient;
use App\Models\QueueToken;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The OPD token queue of a hospital: check-in, call next, consultation and
 * the waiting-room display.
 *
 * Token numbers start at 1 for each doctor, each hospital and each day. The
 * waiting list is served urgent first, then by token number, and a doctor has
 * at most one patient called or in consultation at a time.
 */
class OpdQueueService
{
    private const DISPLAY_NEXT_TOKENS = 3;

    /**
     * Everything the reception page shows for one day.
     *
     * @return array{doctors: list<array<string, mixed>>, awaitingCheckIn: list<array<string, mixed>>, stats: array<string, int|null>}
     */
    public function board(Hospital $hospital, CarbonImmutable $date): array
    {
        $tokens = QueueToken::query()
            ->forHospitalDay($hospital, $date->toDateString())
            ->with('patient:id,name,patient_number,phone')
            ->orderBy('token_number')
            ->get();

        $tokensByDoctor = $tokens->groupBy('doctor_id');

        $doctors = $this->hospitalChambers($hospital)->map(function (DoctorChamber $chamber) use ($tokensByDoctor, $hospital, $date): array {
            $doctorTokens = $tokensByDoctor->get($chamber->doctor_id, collect());

            return [
                'doctor_id'  => $chamber->doctor_id,
                'chamber_id' => $chamber->id,
                'name'       => $this->doctorName($chamber->doctor),
                'chamber'    => $chamber->name,
                'room'       => $this->roomFor($hospital, $chamber->doctor_id, $date),
                'current'    => ($current = $doctorTokens->first(fn (QueueToken $token): bool => $token->status->isWithDoctor()))
                    ? $this->presentToken($current)
                    : null,
                'waiting'   => $this->waitingOrder($doctorTokens)->map(fn (QueueToken $token): array => $this->presentToken($token))->values()->all(),
                'skipped'   => $doctorTokens->where('status', QueueTokenStatus::Skipped)->map(fn (QueueToken $token): array => $this->presentToken($token))->values()->all(),
                'completed' => $doctorTokens->where('status', QueueTokenStatus::Completed)->count(),
            ];
        })->values()->all();

        $calledToday = $tokens->filter(fn (QueueToken $token): bool => $token->called_at !== null && $token->checked_in_at !== null);
        $stillWaiting = $tokens->where('status', QueueTokenStatus::Waiting);

        return [
            'doctors'         => $doctors,
            'awaitingCheckIn' => $this->appointmentsAwaitingCheckIn($hospital, $date),
            'stats'           => [
                'waiting'          => $stillWaiting->count(),
                'with_doctor'      => $tokens->filter(fn (QueueToken $token): bool => $token->status->isWithDoctor())->count(),
                'completed'        => $tokens->where('status', QueueTokenStatus::Completed)->count(),
                'skipped'          => $tokens->where('status', QueueTokenStatus::Skipped)->count(),
                'average_wait_min' => $calledToday->isEmpty()
                    ? null
                    : (int) round($calledToday->avg(fn (QueueToken $token): float => $token->checked_in_at->diffInMinutes($token->called_at))),
                'longest_wait_min' => $stillWaiting->isEmpty()
                    ? null
                    : (int) $stillWaiting->max(fn (QueueToken $token): float => $token->checked_in_at->diffInMinutes(now())),
            ],
        ];
    }

    /**
     * The waiting-room screen: token numbers and rooms only, never patient names.
     *
     * @return list<array{doctor: string, room: string|null, now_serving: int|null, status: string|null, next: list<int>}>
     */
    public function display(Hospital $hospital, CarbonImmutable $date): array
    {
        $tokensByDoctor = QueueToken::query()
            ->forHospitalDay($hospital, $date->toDateString())
            ->orderBy('token_number')
            ->get(['id', 'doctor_id', 'token_number', 'priority', 'status', 'room_label'])
            ->groupBy('doctor_id');

        return $this->hospitalChambers($hospital)
            ->map(function (DoctorChamber $chamber) use ($tokensByDoctor, $hospital, $date): array {
                $tokens = $tokensByDoctor->get($chamber->doctor_id, collect());
                $current = $tokens->first(fn (QueueToken $token): bool => $token->status->isWithDoctor());

                return [
                    'doctor'      => $this->doctorName($chamber->doctor),
                    'room'        => $current?->room_label ?? $this->roomFor($hospital, $chamber->doctor_id, $date),
                    'now_serving' => $current?->token_number,
                    'status'      => $current?->status->value,
                    'next'        => $this->waitingOrder($tokens)->take(self::DISPLAY_NEXT_TOKENS)->pluck('token_number')->values()->all(),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Gives a token to a patient arriving for today's appointment.
     */
    public function checkIn(Hospital $hospital, Appointment $appointment, User $staff, string $priority): QueueToken
    {
        $chamber = DoctorChamber::query()->whereKey($appointment->chamber_id)->where('hospital_id', $hospital->id)->first();

        if ($chamber === null) {
            throw ValidationException::withMessages(['appointment_id' => 'This appointment is not at this hospital.']);
        }

        if (! $appointment->appointment_date->isSameDay(today())) {
            throw ValidationException::withMessages(['appointment_id' => 'Only today\'s appointments can be checked in.']);
        }

        if (in_array($appointment->status, ['cancelled', 'completed', 'absent'], true)) {
            throw ValidationException::withMessages(['appointment_id' => 'This appointment is already '.$appointment->status.'.']);
        }

        if (QueueToken::query()->where('appointment_id', $appointment->id)->exists()) {
            throw ValidationException::withMessages(['appointment_id' => 'This patient is already checked in.']);
        }

        return DB::transaction(function () use ($hospital, $chamber, $appointment, $staff, $priority): QueueToken {
            $token = $this->issueToken($hospital, $chamber, $appointment->patient_id, $staff, $priority, $appointment->id, null);

            if ($appointment->status === 'pending') {
                $appointment->update(['status' => 'confirmed']);
            }

            return $token;
        });
    }

    /**
     * Gives a token to a registered patient who arrives without an appointment.
     */
    public function walkIn(Hospital $hospital, DoctorChamber $chamber, Patient $patient, User $staff, string $priority, ?string $notes): QueueToken
    {
        if ($chamber->hospital_id !== $hospital->id) {
            throw ValidationException::withMessages(['chamber_id' => 'Choose a doctor who sees patients at this hospital.']);
        }

        $alreadyQueued = QueueToken::query()
            ->forHospitalDay($hospital, today()->toDateString())
            ->where('doctor_id', $chamber->doctor_id)
            ->where('patient_id', $patient->id)
            ->whereIn('status', [QueueTokenStatus::Waiting, QueueTokenStatus::Called, QueueTokenStatus::InConsultation])
            ->exists();

        if ($alreadyQueued) {
            throw ValidationException::withMessages(['patient_id' => 'This patient is already in this doctor\'s queue.']);
        }

        return DB::transaction(fn (): QueueToken => $this->issueToken($hospital, $chamber, $patient->id, $staff, $priority, null, $notes));
    }

    /**
     * Calls the next waiting patient (urgent first, then lowest token number).
     */
    public function callNext(Hospital $hospital, int $doctorId, ?string $room): QueueToken
    {
        return DB::transaction(function () use ($hospital, $doctorId, $room): QueueToken {
            $tokens = QueueToken::query()
                ->forHospitalDay($hospital, today()->toDateString())
                ->where('doctor_id', $doctorId)
                ->lockForUpdate()
                ->get();

            $this->ensureDoctorIsFree($tokens);

            $next = $this->waitingOrder($tokens)->first();

            if ($next === null) {
                throw ValidationException::withMessages(['queue' => 'Nobody is waiting for this doctor.']);
            }

            return $this->applyStatus($next, QueueTokenStatus::Called, $room);
        });
    }

    /**
     * Moves one token to a new status, keeping timestamps and the appointment in step.
     */
    public function moveTo(QueueToken $token, QueueTokenStatus $status, ?string $room = null): QueueToken
    {
        return DB::transaction(function () use ($token, $status, $room): QueueToken {
            $token = QueueToken::query()->lockForUpdate()->findOrFail($token->id);

            if (! $token->status->canMoveTo($status)) {
                throw ValidationException::withMessages([
                    'queue' => "Token {$token->token_number} is {$token->status->label()} and cannot be moved to {$status->label()}.",
                ]);
            }

            if ($status === QueueTokenStatus::Called) {
                $this->ensureDoctorIsFree(
                    QueueToken::query()
                        ->where('hospital_id', $token->hospital_id)
                        ->whereDate('queue_date', $token->queue_date)
                        ->where('doctor_id', $token->doctor_id)
                        ->whereKeyNot($token->id)
                        ->lockForUpdate()
                        ->get()
                );
            }

            return $this->applyStatus($token, $status, $room);
        });
    }

    /**
     * Finds registered patients for a walk-in. Partial matches only cover patients
     * this hospital has already seen; anyone else needs their exact phone number or
     * patient number, so the search cannot be used to browse every patient.
     *
     * @return list<array{id: int, name: string, patient_number: string, phone: string|null}>
     */
    public function searchPatients(Hospital $hospital, string $term): array
    {
        $term = trim($term);
        $chamberIds = $hospital->chambers()->select('id');

        $knownPatientIds = Appointment::query()->whereIn('chamber_id', $chamberIds)->select('patient_id')
            ->union(QueueToken::query()->where('hospital_id', $hospital->id)->select('patient_id'));

        return Patient::query()
            ->where(function ($query) use ($term, $knownPatientIds): void {
                $query->where(function ($exact) use ($term): void {
                    $exact->where('phone', $term)->orWhere('patient_number', $term);
                })->orWhere(function ($partial) use ($term, $knownPatientIds): void {
                    $partial->whereIn('id', $knownPatientIds)
                        ->where(function ($match) use ($term): void {
                            $match->where('name', 'like', "%{$term}%")
                                ->orWhere('phone', 'like', "%{$term}%")
                                ->orWhere('patient_number', 'like', "%{$term}%");
                        });
                });
            })
            ->orderBy('name')
            ->limit(10)
            ->get(['id', 'name', 'patient_number', 'phone'])
            ->map(fn (Patient $patient): array => [
                'id'             => $patient->id,
                'name'           => $patient->name,
                'patient_number' => $patient->patient_number,
                'phone'          => $patient->phone,
            ])
            ->all();
    }

    private function issueToken(Hospital $hospital, DoctorChamber $chamber, int $patientId, User $staff, string $priority, ?int $appointmentId, ?string $notes): QueueToken
    {
        $today = today()->toDateString();

        $lastNumber = QueueToken::query()
            ->where('hospital_id', $hospital->id)
            ->where('doctor_id', $chamber->doctor_id)
            ->whereDate('queue_date', $today)
            ->lockForUpdate()
            ->max('token_number');

        return QueueToken::query()->create([
            'hospital_id'    => $hospital->id,
            'chamber_id'     => $chamber->id,
            'doctor_id'      => $chamber->doctor_id,
            'patient_id'     => $patientId,
            'appointment_id' => $appointmentId,
            'queue_date'     => $today,
            'token_number'   => ((int) $lastNumber) + 1,
            'priority'       => $priority,
            'status'         => QueueTokenStatus::Waiting,
            'notes'          => $notes,
            'checked_in_at'  => now(),
            'created_by'     => $staff->id,
        ]);
    }

    private function applyStatus(QueueToken $token, QueueTokenStatus $status, ?string $room): QueueToken
    {
        $changes = ['status' => $status];

        match ($status) {
            QueueTokenStatus::Called => $changes += [
                'called_at'  => now(),
                'room_label' => $room ?: $this->roomFor($token->hospital, $token->doctor_id, CarbonImmutable::parse($token->queue_date)),
            ],
            QueueTokenStatus::InConsultation                         => $changes += ['started_at' => now()],
            QueueTokenStatus::Completed, QueueTokenStatus::Cancelled => $changes += ['finished_at' => now()],
            QueueTokenStatus::Waiting                                => $changes += ['called_at' => null, 'room_label' => null],
            QueueTokenStatus::Skipped                                => null,
        };

        $token->update($changes);

        if ($status === QueueTokenStatus::Completed && $token->appointment_id !== null) {
            Appointment::query()->whereKey($token->appointment_id)->update(['status' => 'completed']);
        }

        return $token->refresh();
    }

    /**
     * @param  Collection<int, QueueToken>  $doctorTokens
     */
    private function ensureDoctorIsFree(Collection $doctorTokens): void
    {
        $current = $doctorTokens->first(fn (QueueToken $token): bool => $token->status->isWithDoctor());

        if ($current !== null) {
            throw ValidationException::withMessages([
                'queue' => "Token {$current->token_number} is still with the doctor. Finish or skip it first.",
            ]);
        }
    }

    /**
     * @param  Collection<int, QueueToken>  $tokens
     * @return Collection<int, QueueToken>
     */
    private function waitingOrder(Collection $tokens): Collection
    {
        return $tokens
            ->where('status', QueueTokenStatus::Waiting)
            ->sortBy([
                fn (QueueToken $a, QueueToken $b): int => ($b->priority === QueueToken::PRIORITY_URGENT) <=> ($a->priority === QueueToken::PRIORITY_URGENT),
                ['token_number', 'asc'],
            ])
            ->values();
    }

    /**
     * @return Collection<int, DoctorChamber>
     */
    private function hospitalChambers(Hospital $hospital): Collection
    {
        return $hospital->chambers()
            ->with('doctor:id,name,first_name,last_name')
            ->orderBy('name')
            ->get(['id', 'hospital_id', 'doctor_id', 'name'])
            ->unique('doctor_id')
            ->values();
    }

    /**
     * Today's appointments at this hospital that have no token yet.
     *
     * @return list<array<string, mixed>>
     */
    private function appointmentsAwaitingCheckIn(Hospital $hospital, CarbonImmutable $date): array
    {
        return Appointment::query()
            ->whereIn('chamber_id', $hospital->chambers()->select('id'))
            ->whereDate('appointment_date', $date->toDateString())
            ->whereIn('status', ['pending', 'confirmed'])
            ->whereNotIn('id', QueueToken::query()->whereNotNull('appointment_id')->select('appointment_id'))
            ->with(['patient:id,name,patient_number', 'doctor:id,name,first_name,last_name'])
            ->orderBy('appointment_time')
            ->get()
            ->map(fn (Appointment $appointment): array => [
                'id'             => $appointment->id,
                'time'           => $appointment->appointment_time?->format('h:i A'),
                'patient'        => $appointment->patient?->name,
                'patient_number' => $appointment->patient?->patient_number,
                'doctor'         => $this->doctorName($appointment->doctor),
            ])
            ->all();
    }

    /**
     * The room a doctor sees patients in today: the roster's room first, then the
     * room recorded on the doctor's department at this hospital.
     */
    private function roomFor(Hospital $hospital, int $doctorId, CarbonImmutable $date): ?string
    {
        $rosterRoom = DB::table('doctor_rosters')
            ->where('hospital_id', $hospital->id)
            ->where('doctor_id', $doctorId)
            ->whereDate('roster_date', $date->toDateString())
            ->where('status', '!=', 'cancelled')
            ->whereNotNull('room_label')
            ->value('room_label');

        if ($rosterRoom) {
            return $rosterRoom;
        }

        $departmentRoom = DB::table('department_doctor')
            ->join('departments', 'departments.id', '=', 'department_doctor.department_id')
            ->where('departments.hospital_id', $hospital->id)
            ->whereNull('departments.deleted_at')
            ->where('department_doctor.user_id', $doctorId)
            ->whereNotNull('department_doctor.room_number')
            ->orderBy('department_doctor.id')
            ->value('department_doctor.room_number');

        return $departmentRoom ? 'Room '.$departmentRoom : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function presentToken(QueueToken $token): array
    {
        return [
            'id'               => $token->id,
            'token_number'     => $token->token_number,
            'priority'         => $token->priority,
            'status'           => $token->status->value,
            'status_label'     => $token->status->label(),
            'patient'          => $token->patient?->name,
            'patient_number'   => $token->patient?->patient_number,
            'from_appointment' => $token->appointment_id !== null,
            'room'             => $token->room_label,
            'notes'            => $token->notes,
            'checked_in_at'    => $token->checked_in_at?->format('h:i A'),
            'waiting_min'      => $token->checked_in_at ? (int) $token->checked_in_at->diffInMinutes($token->called_at ?? now()) : null,
        ];
    }

    private function doctorName(?User $doctor): string
    {
        if ($doctor === null) {
            return 'Doctor';
        }

        $fullName = trim($doctor->first_name.' '.$doctor->last_name);

        return $fullName !== '' ? $fullName : (string) $doctor->name;
    }
}
