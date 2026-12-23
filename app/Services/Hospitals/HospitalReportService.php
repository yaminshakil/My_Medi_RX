<?php

namespace App\Services\Hospitals;

use App\Enums\QueueTokenStatus;
use App\Models\Appointment;
use App\Models\DoctorAttendance;
use App\Models\Hospital;
use App\Models\Prescription;
use App\Models\QueueToken;
use App\Models\User;
use App\Modules\BloodBank\Enums\BagStatus;
use App\Modules\BloodBank\Enums\BloodComponent;
use App\Modules\BloodBank\Enums\BloodGroup;
use App\Modules\BloodBank\Models\BloodBag;
use App\Modules\BloodBank\Models\BloodIssue;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Builds the hospital analytics report: patient visits, appointment outcomes,
 * doctor workload and department utilization for one hospital and date range.
 *
 * Definitions used throughout:
 * - a "visit" (consultation) is a completed appointment, or a walk-in the doctor has seen;
 * - the fulfilment rate is completed / (completed + cancelled + absent), so
 *   appointments that are still pending or confirmed do not count against it;
 * - an appointment belongs to the department the doctor was rostered in that
 *   day at this hospital, otherwise the doctor's first department here.
 */
class HospitalReportService
{
    public const MAX_RANGE_DAYS = 366;

    public const UNASSIGNED_DEPARTMENT = 'Unassigned';

    private const OUTCOME_STATUSES = ['completed', 'cancelled', 'absent'];

    /**
     * @return array{
     *     hospital: array{id: int, name: string},
     *     period: array{from: string, to: string, group_by: string, days: int},
     *     summary: array<string, int|float|null>,
     *     trend: list<array<string, int|float|string|null>>,
     *     doctors: list<array<string, int|float|string|null>>,
     *     departments: list<array<string, int|float|string|null>>,
     *     blood: list<array<string, int|string>>,
     *     attendance: list<array<string, int|float|string>>
     * }
     */
    public function build(Hospital $hospital, CarbonImmutable $from, CarbonImmutable $to, string $groupBy): array
    {
        $chamberIds = $hospital->chambers()->pluck('id');

        $appointmentCounts = $this->appointmentsInRange($chamberIds, $from, $to)
            ->select(['doctor_id', 'appointment_date', 'status', DB::raw('COUNT(*) as total')])
            ->groupBy(['doctor_id', 'appointment_date', 'status'])
            ->toBase()
            ->get()
            ->map(fn (object $row): object => (object) [
                'doctor_id' => (int) $row->doctor_id,
                'date'      => substr((string) $row->appointment_date, 0, 10),
                'status'    => (string) $row->status,
                'total'     => (int) $row->total,
            ]);

        $completedVisits = $this->appointmentsInRange($chamberIds, $from, $to)
            ->where('status', 'completed')
            ->distinct()
            ->toBase()
            ->get(['doctor_id', 'patient_id', 'appointment_date'])
            ->map(fn (object $row): object => (object) [
                'doctor_id'  => (int) $row->doctor_id,
                'patient_id' => (int) $row->patient_id,
                'date'       => substr((string) $row->appointment_date, 0, 10),
            ]);

        // Patients who came without an appointment are visits too, once the doctor has seen them.
        $walkIns = $this->walkIns($hospital)
            ->whereDate('queue_date', '>=', $from->toDateString())
            ->whereDate('queue_date', '<=', $to->toDateString())
            ->toBase()
            ->get(['doctor_id', 'patient_id', 'queue_date'])
            ->map(fn (object $row): object => (object) [
                'doctor_id'  => (int) $row->doctor_id,
                'patient_id' => (int) $row->patient_id,
                'date'       => substr((string) $row->queue_date, 0, 10),
                // Counted as a visit, but not in the appointment rates.
                'status' => 'walk_in',
                'total'  => 1,
            ]);
        $appointmentCounts = $appointmentCounts->concat($walkIns);
        $completedVisits = $completedVisits->concat($walkIns);

        return [
            'hospital' => ['id' => $hospital->id, 'name' => $hospital->hospital_name],
            'period'   => [
                'from'     => $from->toDateString(),
                'to'       => $to->toDateString(),
                'group_by' => $groupBy,
                'days'     => (int) $from->diffInDays($to) + 1,
            ],
            'summary'     => [...$this->summary($hospital, $appointmentCounts, $completedVisits, $chamberIds, $from, $to), 'walk_ins' => $walkIns->count()],
            'trend'       => $this->trend($appointmentCounts, $completedVisits, $from, $to, $groupBy),
            'doctors'     => $this->doctors($hospital, $appointmentCounts, $completedVisits, $chamberIds, $from, $to),
            'departments' => $this->departments($hospital, $appointmentCounts, $from, $to),
            'blood'       => $this->blood($hospital, $from, $to),
            'attendance'  => $this->attendance($hospital, $from, $to),
        ];
    }

    /**
     * @return Builder<QueueToken>
     */
    private function walkIns(Hospital $hospital): Builder
    {
        return QueueToken::query()->where('hospital_id', $hospital->id)->whereNull('appointment_id')->where('status', QueueTokenStatus::Completed);
    }

    /**
     * @param  Collection<int, int>  $chamberIds
     */
    private function appointmentsInRange(Collection $chamberIds, CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        return Appointment::query()
            ->whereIn('chamber_id', $chamberIds)
            ->whereDate('appointment_date', '>=', $from->toDateString())
            ->whereDate('appointment_date', '<=', $to->toDateString());
    }

    /**
     * @param  Collection<int, object>  $appointmentCounts
     * @param  Collection<int, object>  $completedVisits
     * @param  Collection<int, int>  $chamberIds
     * @return array<string, int|float|null>
     */
    private function summary(Hospital $hospital, Collection $appointmentCounts, Collection $completedVisits, Collection $chamberIds, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $outcomes = $this->outcomes($appointmentCounts);

        $firstVisits = Appointment::query()
            ->whereIn('chamber_id', $chamberIds)
            ->where('status', 'completed')
            ->select('patient_id', DB::raw('MIN(appointment_date) as first_visit'))
            ->groupBy('patient_id')
            ->toBase()
            ->get()
            ->concat($this->walkIns($hospital)->select('patient_id', DB::raw('MIN(queue_date) as first_visit'))->groupBy('patient_id')->toBase()->get())
            ->groupBy('patient_id')
            ->map(fn (Collection $visits): object => (object) ['first_visit' => $visits->min('first_visit')]);

        $newPatients = $firstVisits
            ->filter(fn (object $row): bool => substr((string) $row->first_visit, 0, 10) >= $from->toDateString()
                && substr((string) $row->first_visit, 0, 10) <= $to->toDateString())
            ->count();

        return [
            ...$outcomes,
            'unique_patients'   => $completedVisits->pluck('patient_id')->unique()->count(),
            'new_patients'      => $newPatients,
            'cancellation_rate' => $this->percentage($outcomes['cancelled'], $outcomes['appointments']),
            'no_show_rate'      => $this->percentage($outcomes['absent'], $outcomes['appointments']),
        ];
    }

    /**
     * @param  Collection<int, object>  $appointmentCounts
     * @param  Collection<int, object>  $completedVisits
     * @return list<array<string, int|float|string|null>>
     */
    private function trend(Collection $appointmentCounts, Collection $completedVisits, CarbonImmutable $from, CarbonImmutable $to, string $groupBy): array
    {
        $periodKey = fn (string $date): string => $groupBy === 'month' ? substr($date, 0, 7) : $date;

        $countsByPeriod = $appointmentCounts->groupBy(fn (object $row): string => $periodKey($row->date));
        $visitsByPeriod = $completedVisits->groupBy(fn (object $row): string => $periodKey($row->date));

        $periods = $groupBy === 'month'
            ? CarbonPeriod::create($from->startOfMonth(), '1 month', $to->startOfMonth())
            : CarbonPeriod::create($from, '1 day', $to);

        $rows = [];

        foreach ($periods as $start) {
            $key = $groupBy === 'month' ? $start->format('Y-m') : $start->toDateString();
            $outcomes = $this->outcomes($countsByPeriod->get($key, collect()));

            $rows[] = [
                'period' => $key,
                'label'  => $groupBy === 'month' ? $start->format('M Y') : $start->format('d M'),
                ...$outcomes,
                'unique_patients' => $visitsByPeriod->get($key, collect())->pluck('patient_id')->unique()->count(),
            ];
        }

        return $rows;
    }

    /**
     * @param  Collection<int, object>  $appointmentCounts
     * @param  Collection<int, object>  $completedVisits
     * @param  Collection<int, int>  $chamberIds
     * @return list<array<string, int|float|string|null>>
     */
    private function doctors(Hospital $hospital, Collection $appointmentCounts, Collection $completedVisits, Collection $chamberIds, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $departmentsByDoctor = $this->departmentNamesByDoctor($hospital);

        $prescriptionsByDoctor = Prescription::query()
            ->whereIn('chamber_id', $chamberIds)
            ->whereBetween('created_at', [$from->startOfDay(), $to->endOfDay()])
            ->select('doctor_id', DB::raw('COUNT(*) as total'))
            ->groupBy('doctor_id')
            ->pluck('total', 'doctor_id');

        $doctorIds = $hospital->chambers()->pluck('doctor_id')
            ->merge($departmentsByDoctor->keys())
            ->merge($appointmentCounts->pluck('doctor_id'))
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values();

        $names = User::query()->whereKey($doctorIds)->get(['id', 'name', 'first_name', 'last_name'])
            ->mapWithKeys(fn (User $doctor): array => [$doctor->id => $this->displayName($doctor)]);

        $countsByDoctor = $appointmentCounts->groupBy('doctor_id');
        $visitsByDoctor = $completedVisits->groupBy('doctor_id');

        return $doctorIds
            ->map(fn (int $doctorId): array => [
                'doctor_id'   => $doctorId,
                'name'        => $names->get($doctorId, 'Doctor #'.$doctorId),
                'departments' => $departmentsByDoctor->get($doctorId, collect())->implode(', ') ?: null,
                ...$this->outcomes($countsByDoctor->get($doctorId, collect())),
                'unique_patients' => $visitsByDoctor->get($doctorId, collect())->pluck('patient_id')->unique()->count(),
                'prescriptions'   => (int) $prescriptionsByDoctor->get($doctorId, 0),
            ])
            ->sortBy([['completed', 'desc'], ['appointments', 'desc'], ['name', 'asc']])
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, object>  $appointmentCounts
     * @return list<array<string, int|float|string|null>>
     */
    private function departments(Hospital $hospital, Collection $appointmentCounts, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $departments = $hospital->departments()
            ->withCount('doctors')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'name', 'code']);

        $rosters = DB::table('doctor_rosters')
            ->whereNull('deleted_at')
            ->where('hospital_id', $hospital->id)
            ->whereDate('roster_date', '>=', $from->toDateString())
            ->whereDate('roster_date', '<=', $to->toDateString())
            ->where('status', '!=', 'cancelled')
            ->get(['department_id', 'doctor_id', 'roster_date', 'start_time', 'end_time']);

        $rosterDepartment = $rosters->mapWithKeys(fn (object $roster): array => [
            $roster->doctor_id.'|'.substr((string) $roster->roster_date, 0, 10) => (int) $roster->department_id,
        ]);

        $homeDepartment = DB::table('department_doctor')
            ->join('departments', 'departments.id', '=', 'department_doctor.department_id')
            ->where('departments.hospital_id', $hospital->id)
            ->whereNull('departments.deleted_at')
            ->orderBy('department_doctor.id')
            ->get(['department_doctor.user_id', 'department_doctor.department_id'])
            ->unique('user_id')
            ->mapWithKeys(fn (object $row): array => [(int) $row->user_id => (int) $row->department_id]);

        $countsByDepartment = $appointmentCounts->groupBy(
            fn (object $row): int => $rosterDepartment->get($row->doctor_id.'|'.$row->date)
                ?? $homeDepartment->get($row->doctor_id)
                ?? 0
        );

        $totalCompleted = $appointmentCounts->whereIn('status', ['completed', 'walk_in'])->sum('total');
        $rostersByDepartment = $rosters->groupBy('department_id');

        $rows = $departments->map(function ($department) use ($countsByDepartment, $rostersByDepartment, $totalCompleted): array {
            $outcomes = $this->outcomes($countsByDepartment->get($department->id, collect()));
            $shifts = $rostersByDepartment->get($department->id, collect());

            return [
                'department_id' => $department->id,
                'name'          => $department->name,
                'code'          => $department->code,
                'doctors'       => (int) $department->doctors_count,
                ...$outcomes,
                'share_of_visits'  => $this->percentage($outcomes['completed'], $totalCompleted),
                'rostered_shifts'  => $shifts->count(),
                'rostered_hours'   => round($shifts->sum(fn (object $shift): float => $this->shiftHours($shift)), 1),
                'visits_per_shift' => $shifts->isEmpty() ? null : round($outcomes['completed'] / $shifts->count(), 1),
            ];
        });

        $unassigned = $countsByDepartment->get(0);

        if ($unassigned !== null) {
            $outcomes = $this->outcomes($unassigned);
            $rows->push([
                'department_id' => null,
                'name'          => self::UNASSIGNED_DEPARTMENT,
                'code'          => null,
                'doctors'       => null,
                ...$outcomes,
                'share_of_visits'  => $this->percentage($outcomes['completed'], $totalCompleted),
                'rostered_shifts'  => 0,
                'rostered_hours'   => 0.0,
                'visits_per_shift' => null,
            ]);
        }

        return $rows->values()->all();
    }

    /**
     * @param  Collection<int, object>  $rows
     * @return array{appointments: int, completed: int, cancelled: int, absent: int, upcoming: int, fulfilment_rate: float|null}
     */
    private function outcomes(Collection $rows): array
    {
        $byStatus = $rows->groupBy('status')->map(fn (Collection $group): int => (int) $group->sum('total'));

        $completed = $byStatus->get('completed', 0);
        $cancelled = $byStatus->get('cancelled', 0);
        $absent = $byStatus->get('absent', 0);
        $walkIns = $byStatus->get('walk_in', 0);
        $total = (int) $byStatus->sum() - $walkIns;

        return [
            'appointments'    => $total,
            'completed'       => $completed + $walkIns,
            'cancelled'       => $cancelled,
            'absent'          => $absent,
            'upcoming'        => $total - $byStatus->only(self::OUTCOME_STATUSES)->sum(),
            'fulfilment_rate' => $this->percentage($completed, $completed + $cancelled + $absent),
        ];
    }

    /**
     * @return Collection<int, Collection<int, string>>
     */
    private function departmentNamesByDoctor(Hospital $hospital): Collection
    {
        return DB::table('department_doctor')
            ->join('departments', 'departments.id', '=', 'department_doctor.department_id')
            ->where('departments.hospital_id', $hospital->id)
            ->whereNull('departments.deleted_at')
            ->orderBy('departments.name')
            ->get(['department_doctor.user_id', 'departments.name'])
            ->groupBy(fn (object $row): int => (int) $row->user_id)
            ->map(fn (Collection $rows): Collection => $rows->pluck('name'));
    }

    private function shiftHours(object $shift): float
    {
        $start = CarbonImmutable::parse((string) $shift->start_time);
        $end = CarbonImmutable::parse((string) $shift->end_time);

        if ($end->lessThanOrEqualTo($start)) {
            $end = $end->addDay();
        }

        return $start->diffInMinutes($end) / 60;
    }

    private function displayName(User $doctor): string
    {
        $fullName = trim($doctor->first_name.' '.$doctor->last_name);

        return $fullName !== '' ? $fullName : (string) $doctor->name;
    }

    private function percentage(int|float $part, int|float $whole): ?float
    {
        return $whole > 0 ? round($part / $whole * 100, 1) : null;
    }

    /**
     * Blood units per group and component: what is in stock now, and what moved in the period.
     *
     * @return list<array{group: string, component: string, in_stock: int, collected: int, issued: int, discarded: int, expired: int}>
     */
    private function blood(Hospital $hospital, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $bags = fn (): Builder => BloodBag::query()->whereHas('storageUnit', fn (Builder $unit) => $unit->where('hospital_id', $hospital->id));
        $period = [$from->startOfDay(), $to->endOfDay()];
        $key = fn (BloodBag $bag): string => $bag->blood_group->value.'|'.$bag->component->value;
        $count = fn (Builder $query): Collection => $query->get(['id', 'blood_group', 'component'])->countBy($key);

        $counts = [
            'in_stock'  => $count($bags()->where('status', BagStatus::Available)->where('expires_at', '>', now())),
            'collected' => $count($bags()->whereBetween('collected_at', $period)),
            'issued'    => $count($bags()->whereIn('id', BloodIssue::query()->where('hospital_id', $hospital->id)->whereBetween('issued_at', $period)->select('blood_bag_id'))),
            'discarded' => $count($bags()->whereBetween('discarded_at', $period)),
            'expired'   => $count($bags()
                ->whereIn('status', [BagStatus::Expired, BagStatus::Available, BagStatus::Quarantined])
                ->whereBetween('expires_at', [$period[0], $period[1]->min(now())])),
        ];

        $rows = [];

        foreach (BloodGroup::cases() as $group) {
            foreach (BloodComponent::cases() as $component) {
                $row = array_map(fn (Collection $units): int => $units->get("{$group->value}|{$component->value}", 0), $counts);

                if (array_sum($row) > 0) {
                    $rows[] = ['group' => $group->value, 'component' => $component->label(), ...$row];
                }
            }
        }

        return $rows;
    }

    /**
     * Doctors' confirmed check-ins. Hours count only visits that were checked out.
     *
     * @return list<array{doctor_id: int, name: string, days: int, visits: int, hours: float, open: int}>
     */
    private function attendance(Hospital $hospital, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return DoctorAttendance::query()
            ->where('hospital_id', $hospital->id)
            ->whereBetween('checked_in_at', [$from->startOfDay(), $to->endOfDay()])
            ->with('doctor:id,name')
            ->get()
            ->groupBy('doctor_id')
            ->map(fn (Collection $visits, int $doctorId): array => [
                'doctor_id' => $doctorId,
                'name'      => $visits->first()->doctor?->name ?? 'Unknown',
                'days'      => $visits->unique(fn (DoctorAttendance $visit): string => $visit->checked_in_at->toDateString())->count(),
                'visits'    => $visits->count(),
                'hours'     => round($visits->whereNotNull('checked_out_at')->sum(fn (DoctorAttendance $visit): float => $visit->checked_in_at->diffInMinutes($visit->checked_out_at)) / 60, 1),
                'open'      => $visits->whereNull('checked_out_at')->count(),
            ])
            ->sortBy('name')
            ->values()
            ->all();
    }
}
