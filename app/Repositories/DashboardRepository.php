<?php

namespace App\Repositories;

use App\Interfaces\DashboardRepositoryInterface;
use App\Models\Appointment;
use App\Models\Manufacturer;
use App\Models\Medicine;
use App\Models\MenstrualCycleProfile;
use App\Models\Patient;
use App\Models\PregnancyProfile;
use App\Models\Prescription;
use App\Models\User;
use App\Services\MenstrualCycle\MenstrualCycleService;
use App\Services\Pregnancy\PregnancyStatusService;
use Carbon\CarbonPeriod;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class DashboardRepository implements DashboardRepositoryInterface
{
    private const MONTHS_SHOWN = 12;

    protected $user;

    protected $doctor_id;

    protected $patient_id;

    public function __construct(
        private PregnancyStatusService $pregnancyStatusService,
        private MenstrualCycleService $menstrualCycleService,
    ) {
        $this->user = Auth::user();

        if ($this->user->hasRole('Doctor')) {
            $this->doctor_id = $this->user->id;
        } elseif ($this->user->hasRole('Patient')) {
            $this->patient_id = $this->user->patient?->id;
        }
    }

    public function getToken()
    {
        $user = User::where('email', $this->user->email)->first();

        return $user->tokens()->get()->pluck('token');
    }

    public function getTotalMedicine()
    {
        return Medicine::where('doctor_id', $this->doctor_id)->count();
    }

    public function getTotalManufacturer()
    {
        return Manufacturer::count();
    }

    // Eprescription dashboard

    public function ePrescriptionDashboardInfo()
    {
        return $this->practice((int) $this->doctor_id)->put('totalmedicine', $this->getTotalMedicine());
    }

    // Admin Dashboard

    public function getAdminDashboardInfo()
    {
        return $this->practice(null);
    }

    /**
     * The figures of one doctor's practice, or of the whole platform.
     *
     * @return Collection<string, mixed>
     */
    private function practice(?int $doctorId): Collection
    {
        $prescriptions = fn (): Builder => Prescription::query()->when($doctorId !== null, fn (Builder $query) => $query->where('doctor_id', $doctorId));
        $written = $prescriptions()->toBase()
            ->selectRaw('DATE(created_at) as day, COUNT(*) as total')
            ->groupBy('day')
            ->orderBy('day')
            ->pluck('total', 'day')
            ->map(fn ($total): int => (int) $total);

        $daily = collect(CarbonPeriod::create(now()->subDays(30)->startOfDay(), now()->endOfDay()))
            ->mapWithKeys(fn ($date): array => [$date->format('Y-m-d') => $written->get($date->format('Y-m-d'), 0)]);

        $today = fn (): Builder => $prescriptions()->whereDate('created_at', today());
        $visits = fn (): Builder => Appointment::query()->when($doctorId !== null, fn (Builder $query) => $query->where('doctor_id', $doctorId));
        $visitsToday = fn (): Builder => $visits()->whereDate('appointment_date', today())->where('status', '!=', 'cancelled');

        $prescribed = fn (): Builder => Medicine::query()
            ->join('prescription_medicines', 'prescription_medicines.medicine_id', '=', 'medicines.id')
            ->whereIn('prescription_medicines.prescription_id', $prescriptions()->select('id'))
            ->leftJoin('manufacturers', 'manufacturers.id', '=', 'medicines.manufacturer_id')
            ->selectRaw('COUNT(prescription_medicines.id) as total_used')
            ->orderByDesc('total_used')
            ->limit(10);
        $numbered = fn (Medicine $item, int $index): array => ['id' => $index + 1, ...$item->only(['brand_name', 'company_name', 'total_used'])];

        return collect([
            'totalpatients'          => $doctorId === null ? Patient::count() : Patient::query()->treatedBy($doctorId)->count(),
            'totalprescription'      => $prescriptions()->count(),
            'todaytotalprescription' => $today()->count(),
            'todaynewprescriptions'  => $today()->where('is_followup', 0)->count(),
            'todayoldprescriptions'  => $today()->where('is_followup', 1)->count(),
            'monthly'                => $this->byMonth($doctorId, $written),
            'toptenmedicines'        => $prescribed()
                ->addSelect('medicines.brand_name', 'manufacturers.company_name')
                ->groupBy('medicines.id', 'medicines.brand_name', 'manufacturers.company_name')
                ->get()->toBase()->map($numbered),
            'toptencompanies' => $prescribed()
                ->whereNotNull('manufacturers.id')
                ->addSelect('manufacturers.company_name')
                ->groupBy('manufacturers.id', 'manufacturers.company_name')
                ->get()->toBase()->map($numbered),
            'appointments' => [
                'totalappointments'        => $visits()->count(),
                'todaysappointments'       => $visitsToday()->count(),
                'todayonlineappointments'  => $visitsToday()->where('appointment_type', 'online')->count(),
                'todayofflineappointments' => $visitsToday()->where('appointment_type', 'offline')->count(),
            ],
            'dailyPrescriptionformattedData' => collect([
                'dailyPrescriptionlabels'  => $daily->keys()->all(),
                'dailyPrescriptiondataset' => $daily->values()->all(),
            ]),
        ]);
    }

    /**
     * The last twelve months, also those in which nothing happened.
     *
     * A patient counts once a month, however often they came, and only when they were seen: the
     * appointment was completed or a prescription was issued. "New" means never seen before that month.
     *
     * @param  Collection<string, int>  $written  Prescriptions by day
     * @return Collection<int, array{month: string, new_patients: int, returning_patients: int, prescriptions: int}>
     */
    private function byMonth(?int $doctorId, Collection $written): Collection
    {
        $first = now()->startOfMonth()->subMonths(self::MONTHS_SHOWN - 1);
        $mine = fn (Builder $query): Builder => $query->when($doctorId !== null, fn (Builder $query) => $query->where('doctor_id', $doctorId));

        $seen = $mine(Appointment::query())
            ->where('status', 'completed')
            ->whereDate('appointment_date', '<=', today())
            ->selectRaw('patient_id, SUBSTR(appointment_date, 1, 7) as month')
            ->toBase()
            ->union($mine(Prescription::query())
                ->whereIn('status', ['issued', 'completed'])
                ->selectRaw('patient_id, SUBSTR(created_at, 1, 7) as month')
                ->toBase());

        $patients = DB::query()->fromSub($seen, 'seen')
            ->joinSub(
                DB::query()->fromSub($seen, 'visits')->selectRaw('patient_id, MIN(month) as first_month')->groupBy('patient_id'),
                'firsts',
                'firsts.patient_id',
                '=',
                'seen.patient_id',
            )
            ->where('seen.month', '>=', $first->format('Y-m'))
            ->groupBy('seen.month')
            ->selectRaw('seen.month as month, COUNT(*) as total, SUM(CASE WHEN seen.month = firsts.first_month THEN 1 ELSE 0 END) as new_patients')
            ->get()
            ->keyBy('month');

        $prescriptions = $written->groupBy(fn (int $total, string $day): string => substr($day, 0, 7), true)->map->sum();

        return collect(range(0, self::MONTHS_SHOWN - 1))->map(function (int $index) use ($first, $patients, $prescriptions): array {
            $month = $first->copy()->addMonths($index)->format('Y-m');
            $new = (int) ($patients[$month]->new_patients ?? 0);

            return [
                'month'              => $month,
                'new_patients'       => $new,
                'returning_patients' => (int) ($patients[$month]->total ?? 0) - $new,
                'prescriptions'      => (int) $prescriptions->get($month, 0),
            ];
        });
    }

    // Eprescription dashboard

    public function patientDashboardInfo(): array
    {
        $patient = $this->user->patient;
        $now = now();
        $today = $now->toDateString();

        $todayLogCounts = $patient
            ? $patient->medicationLogs()
                ->whereDate('scheduled_at', $today)
                ->select('status')
                ->selectRaw('COUNT(*) as total')
                ->groupBy('status')
                ->pluck('total', 'status')
                ->all()
            : [];

        $adherenceLogCounts = $patient
            ? $patient->medicationLogs()
                ->whereBetween('scheduled_at', [
                    $now->copy()->subDays(29)->startOfDay(),
                    $now->copy()->endOfDay(),
                ])
                ->where(fn ($dose) => $dose->where('scheduled_at', '<=', $now)->orWhere('status', 'taken'))
                ->whereIn('status', ['taken', 'missed', 'skipped'])
                ->select('status')
                ->selectRaw('COUNT(*) as total')
                ->groupBy('status')
                ->pluck('total', 'status')
                ->all()
            : [];

        $overdueUpcomingCount = $patient
            ? $patient->medicationLogs()
                ->whereDate('scheduled_at', $today)
                ->where('status', 'upcoming')
                ->overdue()
                ->count()
            : 0;

        if ($overdueUpcomingCount > 0) {
            $todayLogCounts['missed'] = (int) ($todayLogCounts['missed'] ?? 0)
                + $overdueUpcomingCount;
            $todayLogCounts['upcoming'] = max(
                0,
                (int) ($todayLogCounts['upcoming'] ?? 0) - $overdueUpcomingCount
            );
        }

        $todayTaken = (int) ($todayLogCounts['taken'] ?? 0);
        $todayMissed = (int) ($todayLogCounts['missed'] ?? 0);
        $todayUpcoming = (int) ($todayLogCounts['upcoming'] ?? 0);
        $todaySkipped = (int) ($todayLogCounts['skipped'] ?? 0);
        $todaySnoozed = (int) ($todayLogCounts['snoozed'] ?? 0);
        $eligibleDoses = (int) ($adherenceLogCounts['taken'] ?? 0)
            + (int) ($adherenceLogCounts['missed'] ?? 0);
        $adherenceTaken = (int) ($adherenceLogCounts['taken'] ?? 0);
        $latestVital = $patient?->latestVital()->first();

        return [
            'name'                 => $this->user->name ?? $patient?->name ?? 'Patient',
            'totalappoinments'     => $patient?->appointments()->count() ?? 0,
            'newappointments'      => $patient?->appointments()->where('status', 'pending')->count() ?? 0,
            'upcomingAppointments' => $patient?->appointments()
                ->whereDate('appointment_date', '>=', $today)
                ->where('status', '!=', 'completed')
                ->count() ?? 0,
            'totalprescriptions'  => $patient?->prescriptions()->count() ?? 0,
            'activePrescriptions' => $patient?->prescriptions()
                ->where('status', 'issued')
                ->count() ?? 0,
            'medications' => [
                'active' => $patient?->medications()
                    ->where('status', 'active')
                    ->count() ?? 0,
                'today' => [
                    'total'    => array_sum(array_map('intval', $todayLogCounts)),
                    'taken'    => $todayTaken,
                    'missed'   => $todayMissed,
                    'upcoming' => $todayUpcoming,
                    'skipped'  => $todaySkipped,
                    'snoozed'  => $todaySnoozed,
                ],
                'adherence' => [
                    'total'      => $eligibleDoses,
                    'taken'      => $adherenceTaken,
                    'missed'     => $eligibleDoses - $adherenceTaken,
                    'skipped'    => (int) ($adherenceLogCounts['skipped'] ?? 0),
                    'percentage' => $eligibleDoses > 0
                        ? round(($adherenceTaken / $eligibleDoses) * 100, 2)
                        : null,
                ],
            ],
            'vitals' => [
                'recordedAt'       => $latestVital?->created_at?->toDateString(),
                'bloodPressure'    => $latestVital?->blood_pressure,
                'heartRate'        => $latestVital?->heart_rate,
                'oxygenSaturation' => $latestVital?->oxygen_saturation,
                'temperature'      => $latestVital?->temperature,
                'weight'           => $latestVital?->weight,
                'bmi'              => $latestVital?->bmi,
            ],
            'pregnancy' => $this->pregnancyDashboardInfo(),
            'cycle'     => $this->menstrualCycleDashboardInfo(),
        ];
    }

    private function pregnancyDashboardInfo(): array
    {
        $profile = PregnancyProfile::query()
            ->where('user_id', $this->user->id)
            ->first();

        if (! $profile) {
            return ['status' => 'not_started'];
        }

        if (! $profile->is_active) {
            return ['status' => 'inactive'];
        }

        $lastMenstrualPeriod = $profile->last_menstrual_period;

        if (
            ! $lastMenstrualPeriod
            || $lastMenstrualPeriod->isFuture()
            || $lastMenstrualPeriod->diffInDays(today()) > 300
        ) {
            return ['status' => 'needs_review'];
        }

        $status = $this->pregnancyStatusService->getStatus($profile);

        return [
            'status'           => 'active',
            'currentWeek'      => $status['currentWeek'],
            'daysToGo'         => $status['daysToGo'],
            'estimatedDueDate' => $status['estimatedDueDate'],
        ];
    }

    private function menstrualCycleDashboardInfo(): array
    {
        $profile = MenstrualCycleProfile::query()
            ->where('user_id', $this->user->id)
            ->first();

        if (! $profile) {
            return ['status' => 'not_started'];
        }

        if (! $profile->is_active) {
            return ['status' => 'inactive'];
        }

        $status = $this->menstrualCycleService->getStatus($profile);

        return [
            'status'          => 'active',
            'currentCycleDay' => $status['currentCycleDay'],
            'phase'           => $status['phase'],
            'nextPeriod'      => $status['predictions']['nextPeriod']['date'] ?? null,
        ];
    }
}
