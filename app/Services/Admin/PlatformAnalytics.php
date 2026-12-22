<?php

namespace App\Services\Admin;

use App\Models\Doctor;
use App\Models\MedicationLog;
use App\Models\PatientMedication;
use App\Models\Prescription;
use App\Models\PrescriptionScan;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * How the whole platform grows and is used.
 */
class PlatformAnalytics
{
    /** Interval => how many of them are shown. */
    public const INTERVALS = ['daily' => 30, 'weekly' => 12, 'monthly' => 12];

    /** A finished course counts as completed when this share of its doses was taken. */
    private const COMPLETED_FROM = 80;

    /**
     * @return array<string, mixed>
     */
    public function report(string $interval): array
    {
        $periods = $this->periods($interval);
        $from = $periods->first()['from'];

        return [
            'interval'      => $interval,
            'from'          => $from->toDateString(),
            'growth'        => $this->growth($periods, $from),
            'prescriptions' => $this->prescriptions($periods, $from),
            'regions'       => $this->regions($from),
            'adherence'     => $this->adherence($periods, $from),
        ];
    }

    /**
     * @return Collection<int, array{key: string, from: CarbonImmutable}>
     */
    private function periods(string $interval): Collection
    {
        $now = CarbonImmutable::now();

        return collect(range(self::INTERVALS[$interval] - 1, 0))->map(function (int $back) use ($interval, $now): array {
            $from = match ($interval) {
                'daily'  => $now->subDays($back)->startOfDay(),
                'weekly' => $now->subWeeks($back)->startOfWeek(),
                default  => $now->startOfMonth()->subMonths($back),
            };

            return ['key' => $from->toDateString(), 'from' => $from];
        });
    }

    /**
     * Adds daily numbers up to the chosen interval, with zero where nothing happened.
     *
     * @param  Collection<int, array{key: string, from: CarbonImmutable}>  $periods
     * @param  Collection<string, int|string>  $daily
     * @return Collection<string, int>
     */
    private function spread(Collection $periods, Collection $daily): Collection
    {
        $totals = $periods->mapWithKeys(fn (array $period): array => [$period['key'] => 0])->all();
        $starts = $periods->pluck('key')->reverse();

        foreach ($daily as $day => $total) {
            $key = $starts->first(fn (string $start): bool => $start <= (string) $day);

            if ($key !== null) {
                $totals[$key] += (int) $total;
            }
        }

        return collect($totals);
    }

    /**
     * @param  Collection<int, array{key: string, from: CarbonImmutable}>  $periods
     * @return array<string, mixed>
     */
    private function growth(Collection $periods, CarbonImmutable $from): array
    {
        $new = fn (string $role): Collection => $this->spread($periods, User::query()->toBase()
            ->join('model_has_roles', fn ($join) => $join->on('model_has_roles.model_id', '=', 'users.id')->where('model_has_roles.model_type', User::class))
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('roles.name', $role)
            ->where('users.created_at', '>=', $from)
            ->groupByRaw('DATE(users.created_at)')
            ->selectRaw('DATE(users.created_at) as day, COUNT(DISTINCT users.id) as total')
            ->pluck('total', 'day'));
        $patients = $new('Patient');
        $doctors = $new('Doctor');
        $count = fn (string $role): int => User::query()->whereHas('roles', fn ($query) => $query->where('name', $role))->count();

        return [
            'totalPatients'   => $count('Patient'),
            'totalDoctors'    => $count('Doctor'),
            'approvedDoctors' => Doctor::query()->whereHas('user')->where('verification_status', 'approved')->count(),
            'series'          => $patients->map(fn (int $total, string $day): array => ['date' => $day, 'patients' => $total, 'doctors' => $doctors[$day]])->values(),
        ];
    }

    /**
     * @param  Collection<int, array{key: string, from: CarbonImmutable}>  $periods
     * @return array<string, mixed>
     */
    private function prescriptions(Collection $periods, CarbonImmutable $from): array
    {
        $written = $this->spread($periods, Prescription::query()->where('created_at', '>=', $from)->toBase()
            ->groupByRaw('DATE(created_at)')->selectRaw('DATE(created_at) as day, COUNT(*) as total')->pluck('total', 'day'));
        $scanned = $this->spread($periods, PrescriptionScan::query()->where('created_at', '>=', $from)->toBase()
            ->groupByRaw('DATE(created_at)')->selectRaw('DATE(created_at) as day, COUNT(*) as total')->pluck('total', 'day'));

        return [
            'total'       => Prescription::query()->count(),
            'inPeriod'    => $written->sum(),
            'scans'       => $scanned->sum(),
            'redeemed'    => PrescriptionScan::query()->where('created_at', '>=', $from)->whereIn('source', ['patient', 'pharmacy'])->distinct()->count('prescription_id'),
            'scanSources' => PrescriptionScan::query()->where('created_at', '>=', $from)->toBase()->groupBy('source')->selectRaw('source, COUNT(*) as total')->pluck('total', 'source'),
            'series'      => $written->map(fn (int $total, string $day): array => ['date' => $day, 'prescriptions' => $total, 'scans' => $scanned[$day]])->values(),
        ];
    }

    /**
     * Where prescriptions are written: the chamber's city, or the patient's when there is none.
     *
     * @return list<array{region: ?string, total: int}>
     */
    private function regions(CarbonImmutable $from): array
    {
        return DB::table('prescriptions')
            ->leftJoin('doctor_chambers', 'doctor_chambers.id', '=', 'prescriptions.chamber_id')
            ->leftJoin('patients', 'patients.id', '=', 'prescriptions.patient_id')
            ->whereNull('prescriptions.deleted_at')
            ->where('prescriptions.created_at', '>=', $from)
            ->selectRaw("COALESCE(NULLIF(TRIM(doctor_chambers.city), ''), NULLIF(TRIM(patients.city), '')) as region, COUNT(*) as total")
            ->groupBy('region')
            ->get()
            // "dhaka" and "Dhaka" are one place.
            ->groupBy(fn (object $row): string => mb_convert_case((string) $row->region, MB_CASE_TITLE))
            ->map(fn (Collection $rows, string $region): array => ['region' => $region === '' ? null : $region, 'total' => (int) $rows->sum('total')])
            ->sortByDesc('total')->take(15)->values()->all();
    }

    /**
     * @param  Collection<int, array{key: string, from: CarbonImmutable}>  $periods
     * @return array<string, mixed>
     */
    private function adherence(Collection $periods, CarbonImmutable $from): array
    {
        $doses = MedicationLog::query()->dueOrTaken()
            ->where('scheduled_at', '>=', $from)->where('scheduled_at', '<=', now()->endOfDay())
            ->whereIn('status', ['taken', 'missed', 'skipped'])
            ->toBase()->groupByRaw('DATE(scheduled_at), status')
            ->selectRaw('DATE(scheduled_at) as day, status, COUNT(*) as total')->get();
        $of = fn (string $status): Collection => $this->spread($periods, $doses->where('status', $status)->pluck('total', 'day'));
        $taken = $of('taken');
        $missed = $of('missed');
        $rate = fn (int $yes, int $no): ?float => $yes + $no > 0 ? round($yes / ($yes + $no) * 100, 1) : null;

        // Courses that ended in this time, and the doses that were due in each.
        $courses = PatientMedication::query()
            ->whereNotNull('end_date')->whereDate('end_date', '>=', $from)->whereDate('end_date', '<', today())
            ->withCount(['logs as taken_count' => fn ($query) => $query->where('status', 'taken'), 'logs as missed_count' => fn ($query) => $query->where('status', 'missed')])
            ->toBase()->get()
            ->filter(fn (object $course): bool => $course->taken_count + $course->missed_count > 0);
        $completed = $courses->filter(fn (object $course): bool => $rate((int) $course->taken_count, (int) $course->missed_count) >= self::COMPLETED_FROM)->count();

        return [
            'rate'             => $rate($taken->sum(), $missed->sum()),
            'taken'            => $taken->sum(),
            'missed'           => $missed->sum(),
            'skipped'          => $of('skipped')->sum(),
            'patients'         => MedicationLog::query()->dueOrTaken()->where('scheduled_at', '>=', $from)->whereIn('status', ['taken', 'missed'])->distinct()->count('patient_id'),
            'finishedCourses'  => $courses->count(),
            'completedCourses' => $completed,
            'completionRate'   => $courses->isEmpty() ? null : round($completed / $courses->count() * 100, 1),
            'completedFrom'    => self::COMPLETED_FROM,
            'series'           => $taken->map(fn (int $total, string $day): array => ['date' => $day, 'rate' => $rate($total, $missed[$day])])->values(),
        ];
    }
}
