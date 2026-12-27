<?php

namespace App\Services\Hospitals;

use App\Enums\QueueTokenStatus;
use App\Models\Appointment;
use App\Models\DischargeSummary;
use App\Models\DoctorChamber;
use App\Models\DoctorLeave;
use App\Models\DoctorRoster;
use App\Models\Hospital;
use App\Models\PatientDocument;
use App\Models\Prescription;
use App\Models\QueueToken;
use App\Models\User;
use App\Services\BanglaText;
use App\Services\Eprescriptions\AppointmentBookingRules;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The live part of the hospital dashboard: today's numbers, who is on duty
 * right now and a feed of what has happened recently.
 */
class HospitalDashboardService
{
    public const FEED_LIMIT = 25;

    public const FEED_DAYS = 7;

    public function __construct(private HospitalPatients $hospitalPatients, private AppointmentBookingRules $bookingRules) {}

    /**
     * @return array{metrics: array<string, int>, onDuty: list<array<string, mixed>>, activity: list<array<string, mixed>>, updatedAt: string}
     */
    public function live(Hospital $hospital, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $onDuty = $this->onDuty($hospital, $now);

        return [
            'metrics'   => $this->metrics($hospital, $now, $onDuty),
            'onDuty'    => $onDuty,
            'activity'  => $this->activity($hospital, $now),
            'updatedAt' => $now->toIso8601String(),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $onDuty
     * @return array<string, int>
     */
    private function metrics(Hospital $hospital, CarbonImmutable $now, array $onDuty): array
    {
        $today = $now->toDateString();
        $appointmentsToday = Appointment::query()
            ->whereIn('chamber_id', $hospital->chambers()->select('id'))
            ->whereDate('appointment_date', $today)
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $queueToday = QueueToken::query()
            ->forHospitalDay($hospital, $today)
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return [
            'registeredPatients'   => DB::query()->fromSub($this->hospitalPatients->knownIds($hospital), 'known')->count(),
            'appointmentsToday'    => (int) $appointmentsToday->sum(),
            'completedToday'       => (int) ($appointmentsToday['completed'] ?? 0),
            'remainingToday'       => (int) (($appointmentsToday['pending'] ?? 0) + ($appointmentsToday['confirmed'] ?? 0)),
            'doctorsOnDutyNow'     => collect($onDuty)->where('state', 'on_duty')->count(),
            'doctorsRosteredToday' => collect($onDuty)->whereIn('state', ['on_duty', 'later', 'finished'])->unique('doctorId')->count(),
            'doctorsOnLeave'       => collect($onDuty)->where('state', 'on_leave')->count(),
            'waitingNow'           => (int) ($queueToday[QueueTokenStatus::Waiting->value] ?? 0),
            'withDoctorNow'        => (int) (($queueToday[QueueTokenStatus::Called->value] ?? 0) + ($queueToday[QueueTokenStatus::InConsultation->value] ?? 0)),
        ];
    }

    /**
     * Today's roster, each shift marked as on duty now, later today or finished,
     * plus doctors on approved leave today. A doctor on leave right now is shown
     * as on leave even if a shift was rostered.
     *
     * @return list<array<string, mixed>>
     */
    public function onDuty(Hospital $hospital, CarbonImmutable $now): array
    {
        $today = $now->toDateString();
        $time = $now->format('H:i:s');

        $leaves = DoctorLeave::query()
            ->where('hospital_id', $hospital->id)
            ->where('status', 'approved')
            ->whereDate('start_date', '<=', $today)
            ->whereDate('end_date', '>=', $today)
            ->with('doctor:id,name,first_name,last_name')
            ->get();

        $onLeaveNow = $leaves
            ->filter(fn (DoctorLeave $leave): bool => $leave->start_time === null
                || ($leave->start_time <= $time && $leave->end_time >= $time))
            ->keyBy('doctor_id');

        $stateOf = fn (int $doctorId, string $from, string $to): string => match (true) {
            $onLeaveNow->has($doctorId)                                            => 'on_leave',
            $from <= $time && ($to > $time || ShiftTimes::isOvernight($from, $to)) => 'on_duty',
            $from > $time                                                          => 'later',
            default                                                                => 'finished',
        };

        $shifts = DoctorRoster::query()
            ->where('hospital_id', $hospital->id)
            ->whereDate('roster_date', '>=', $now->subDay()->toDateString())
            ->whereDate('roster_date', '<=', $today)
            ->where('status', '!=', 'cancelled')
            ->with(['doctor:id,name,first_name,last_name', 'department:id,name'])
            ->orderBy('start_time')
            ->get()
            // Yesterday's night shift counts until it ends this morning.
            ->filter(fn (DoctorRoster $shift): bool => $shift->roster_date->toDateString() === $today
                || (ShiftTimes::isOvernight($shift->start_time, $shift->end_time) && $shift->end_time > $time))
            ->map(function (DoctorRoster $shift) use ($stateOf, $onLeaveNow, $today): array {
                $isFromYesterday = $shift->roster_date->toDateString() !== $today;

                return [
                    'doctorId'   => $shift->doctor_id,
                    'doctor'     => $this->personName($shift->doctor),
                    'department' => $shift->department?->name,
                    'room'       => $shift->room_label,
                    'from'       => substr($shift->start_time, 0, 5),
                    'to'         => substr($shift->end_time, 0, 5),
                    'state'      => match (true) {
                        ! $isFromYesterday                  => $stateOf($shift->doctor_id, $shift->start_time, $shift->end_time),
                        $onLeaveNow->has($shift->doctor_id) => 'on_leave',
                        default                             => 'on_duty',
                    },
                ];
            })
            ->values();

        // Doctors without a rostered shift today still work their weekly or visiting hours.
        $visiting = $hospital->chambers()
            ->whereNull('ended_at')
            ->whereNotIn('doctor_id', $shifts->pluck('doctorId'))
            ->with(['doctor:id,name,first_name,last_name', 'doctor.departments' => fn ($query) => $query->where('departments.hospital_id', $hospital->id)])
            ->get()
            ->unique('doctor_id')
            ->flatMap(fn (DoctorChamber $chamber): Collection => $this->bookingRules->hoursOn($chamber, $now)
                ->map(fn (array $hours): array => [
                    'doctorId'   => $chamber->doctor_id,
                    'doctor'     => $this->personName($chamber->doctor),
                    'department' => $chamber->doctor?->departments->first()?->name,
                    'room'       => $chamber->doctor?->departments->first()?->pivot->room_number,
                    'from'       => $hours['from'],
                    'to'         => $hours['to'],
                    'state'      => $stateOf($chamber->doctor_id, $hours['from'].':00', $hours['to'].':00'),
                ]));

        $shifts = $shifts->concat($visiting);

        $leaveRows = $leaves
            ->reject(fn (DoctorLeave $leave): bool => $shifts->contains('doctorId', $leave->doctor_id))
            ->map(fn (DoctorLeave $leave): array => [
                'doctorId'   => $leave->doctor_id,
                'doctor'     => $this->personName($leave->doctor),
                'department' => null,
                'room'       => null,
                'from'       => $leave->start_time ? substr($leave->start_time, 0, 5) : null,
                'to'         => $leave->end_time ? substr($leave->end_time, 0, 5) : null,
                'state'      => 'on_leave',
            ]);

        $order = ['on_duty' => 0, 'later' => 1, 'finished' => 2, 'on_leave' => 3];

        return $shifts->concat($leaveRows)
            ->sortBy(fn (array $row): string => $order[$row['state']].($row['from'] ?? '99:99'))
            ->values()
            ->all();
    }

    /**
     * The newest events from the last week, newest first.
     *
     * @return list<array{type: string, title: string, detail: string|null, at: string}>
     */
    private function activity(Hospital $hospital, CarbonImmutable $now): array
    {
        $since = $now->subDays(self::FEED_DAYS);
        $chamberIds = $hospital->chambers()->select('id');
        $limit = self::FEED_LIMIT;

        $events = collect()
            ->concat(
                Appointment::query()
                    ->whereIn('chamber_id', $chamberIds)
                    ->where('created_at', '>=', $since)
                    ->with(['patient:id,name', 'doctor:id,name,first_name,last_name'])
                    ->latest()
                    ->limit($limit)
                    ->get()
                    ->map(fn (Appointment $appointment): array => $this->event(
                        'booking',
                        BanglaText::choose('New appointment: ', 'নতুন অ্যাপয়েন্টমেন্ট: ').($appointment->patient?->name ?? BanglaText::choose('Patient', 'রোগী')),
                        BanglaText::choose(
                            'with '.$this->personName($appointment->doctor).' on '.BanglaText::dayAndMonth($appointment->appointment_date),
                            $this->personName($appointment->doctor).', '.BanglaText::dayAndMonth($appointment->appointment_date),
                        ),
                        $appointment->created_at,
                    ))
            )
            ->concat(
                Appointment::query()
                    ->whereIn('chamber_id', $chamberIds)
                    ->whereIn('status', ['cancelled', 'absent'])
                    ->where('updated_at', '>=', $since)
                    ->with('patient:id,name')
                    ->latest('updated_at')
                    ->limit($limit)
                    ->get()
                    ->map(fn (Appointment $appointment): array => $this->event(
                        $appointment->status === 'cancelled' ? 'cancellation' : 'no_show',
                        ($appointment->status === 'cancelled'
                            ? BanglaText::choose('Appointment cancelled: ', 'অ্যাপয়েন্টমেন্ট বাতিল: ')
                            : BanglaText::choose('Did not attend: ', 'আসেননি: ')
                        ).($appointment->patient?->name ?? BanglaText::choose('Patient', 'রোগী')),
                        BanglaText::choose('for ', 'তারিখ: ').BanglaText::dayAndMonth($appointment->appointment_date),
                        $appointment->updated_at,
                    ))
            )
            ->concat(
                QueueToken::query()
                    ->where('hospital_id', $hospital->id)
                    ->where('checked_in_at', '>=', $since)
                    ->with(['patient:id,name', 'doctor:id,name,first_name,last_name'])
                    ->latest('checked_in_at')
                    ->limit($limit)
                    ->get()
                    ->map(fn (QueueToken $token): array => $this->event(
                        'check_in',
                        BanglaText::choose(
                            "Checked in: {$token->patient?->name} (token {$token->token_number})",
                            "এসেছেন: {$token->patient?->name} (টোকেন ".BanglaText::digits((string) $token->token_number).')',
                        ),
                        BanglaText::choose('for ', 'ডাক্তার: ').$this->personName($token->doctor),
                        $token->checked_in_at,
                    ))
            )
            ->concat(
                QueueToken::query()
                    ->where('hospital_id', $hospital->id)
                    ->where('status', QueueTokenStatus::Completed)
                    ->where('finished_at', '>=', $since)
                    ->with(['patient:id,name', 'doctor:id,name,first_name,last_name'])
                    ->latest('finished_at')
                    ->limit($limit)
                    ->get()
                    ->map(fn (QueueToken $token): array => $this->event(
                        'consultation',
                        BanglaText::choose('Consultation completed: ', 'দেখা শেষ: ').($token->patient?->name ?? BanglaText::choose('Patient', 'রোগী')),
                        BanglaText::choose('with ', 'ডাক্তার: ').$this->personName($token->doctor),
                        $token->finished_at,
                    ))
            )
            ->concat(
                Prescription::query()
                    ->whereIn('chamber_id', $chamberIds)
                    ->where('created_at', '>=', $since)
                    ->with(['patient:id,name', 'doctor:id,name,first_name,last_name'])
                    ->latest()
                    ->limit($limit)
                    ->get()
                    ->map(fn (Prescription $prescription): array => $this->event(
                        'prescription',
                        BanglaText::choose('Prescription issued: ', 'প্রেসক্রিপশন দেওয়া হয়েছে: ').($prescription->patient?->name ?? BanglaText::choose('Patient', 'রোগী')),
                        BanglaText::choose('by ', 'ডাক্তার: ').$this->personName($prescription->doctor),
                        $prescription->created_at,
                    ))
            )
            ->concat(
                PatientDocument::query()
                    ->where('hospital_id', $hospital->id)
                    ->where('created_at', '>=', $since)
                    ->with('patient:id,name')
                    ->latest()
                    ->limit($limit)
                    ->get()
                    ->map(fn (PatientDocument $document): array => $this->event(
                        'document',
                        BanglaText::choose(
                            "{$document->category->label()} uploaded: {$document->title}",
                            "{$document->category->banglaLabel()} যোগ হয়েছে: {$document->title}",
                        ),
                        BanglaText::choose('for ', 'রোগী: ').($document->patient?->name ?? BanglaText::choose('a patient', 'নাম নেই')),
                        $document->created_at,
                    ))
            )
            ->concat(
                DischargeSummary::query()
                    ->where('hospital_id', $hospital->id)
                    ->where('status', DischargeSummary::STATUS_FINALIZED)
                    ->where('finalized_at', '>=', $since)
                    ->with('patient:id,name')
                    ->latest('finalized_at')
                    ->limit($limit)
                    ->get()
                    ->map(fn (DischargeSummary $summary): array => $this->event(
                        'discharge',
                        BanglaText::choose('Patient discharged: ', 'ছাড়া পেয়েছেন: ').($summary->patient?->name ?? BanglaText::choose('Patient', 'রোগী')),
                        $summary->final_diagnosis,
                        $summary->finalized_at,
                    ))
            );

        return $events
            ->filter(fn (array $event): bool => $event['at'] !== null)
            ->sortByDesc('at')
            ->take($limit)
            ->values()
            ->all();
    }

    /**
     * @return array{type: string, title: string, detail: string|null, at: string|null}
     */
    private function event(string $type, string $title, ?string $detail, mixed $at): array
    {
        return [
            'type'   => $type,
            'title'  => $title,
            'detail' => $detail,
            'at'     => $at ? CarbonImmutable::parse($at)->toIso8601String() : null,
        ];
    }

    private function personName(?User $user): string
    {
        if ($user === null) {
            return BanglaText::choose('a doctor', 'একজন ডাক্তার');
        }

        $fullName = trim($user->first_name.' '.$user->last_name);

        return $fullName !== '' ? $fullName : (string) $user->name;
    }
}
