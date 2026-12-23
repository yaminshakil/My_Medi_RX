<?php

namespace App\Repositories;

use App\Interfaces\DashboardRepositoryInterface;
use App\Models\Appointment;
use App\Models\DoctorAssistant;
use App\Models\Manufacturer;
use App\Models\Medicine;
use App\Models\MenstrualCycleProfile;
use App\Models\Patient;
use App\Models\PregnancyProfile;
use App\Models\Prescription;
use App\Models\User;
use App\Services\MenstrualCycle\MenstrualCycleService;
use App\Services\Pregnancy\PregnancyStatusService;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class DashboardRepository implements DashboardRepositoryInterface
{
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
        } elseif ($this->user->hasRole('Assistant')) {
            $this->doctor_id = DoctorAssistant::where('user_id', $this->user->id)
                ->value('doctor_id');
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
        $dailyrawdata = Prescription::query()->toBase()
            ->join('users', 'prescriptions.doctor_id', '=', 'users.id')
            ->select(
                DB::raw('DATE(prescriptions.created_at) as date'),
                'users.id as doctor_id',
                'users.name as doctor_name',
                DB::raw('COUNT(prescriptions.id) as total')
            )
            ->groupBy(
                DB::raw('DATE(prescriptions.created_at)'),
                'users.id',
                'users.name'
            )
            ->orderBy('date')
            ->get();

        $dailychartData = $this->transformPrescriptionData($dailyrawdata);

        return $this->practice(null)->merge([
            'dailychartData' => $dailychartData['data'],
            'doctorsMap'     => $dailychartData['doctors'],
        ]);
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

        $monthly = $written
            ->groupBy(fn (int $total, string $day): string => substr($day, 0, 7), true)
            ->map(fn (Collection $days, string $month): array => [
                'total' => $days->sum(),
                'month' => Carbon::parse("{$month}-01")->format('F'),
                'year'  => (int) substr($month, 0, 4),
            ])
            ->values();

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
            'monthlyPrescribes'      => response()->json($monthly),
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
                'recordedAt'       => $latestVital?->created_at?->format('M j, Y'),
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
            'nextPeriod'      => $status['predictions']['nextPeriod']['dateFormatted'] ?? null,
        ];
    }

    public function transformPrescriptionData($raw)
    {
        if ($raw->isEmpty()) {
            return [
                'data'    => [],
                'doctors' => [],
            ];
        }

        // Build unique doctor list: id => name
        $doctorsById = [];
        foreach ($raw as $row) {
            $doctorsById[$row->doctor_id] = $row->doctor_name;
        }

        // date range
        $minDate = Carbon::parse($raw->min('date'));
        $maxDate = Carbon::parse($raw->max('date'));

        // lookup[date][doctor_id] = total
        $lookup = [];
        foreach ($raw as $row) {
            $lookup[$row->date][$row->doctor_id] = (int) $row->total;
        }

        $result = [];
        for ($d = $minDate->copy(); $d->lte($maxDate); $d->addDay()) {
            $dateStr = $d->toDateString();
            $entry = ['date' => $dateStr];

            foreach ($doctorsById as $id => $name) {
                $key = "doctor_{$id}";
                $entry[$key] = $lookup[$dateStr][$id] ?? 0;
            }

            $result[] = $entry;
        }

        // Make doctors map matching keys used in data
        // Option: include id in label if you want legend to disambiguate identical names
        $doctorsMap = [];
        foreach ($doctorsById as $id => $name) {
            // Toggle this string to include the id in legend if desired:
            $doctorsMap["doctor_{$id}"] = $name;                 // "Dr. Ali"
            // $doctorsMap["doctor_{$id}"] = "{$name} (#{$id})"; // "Dr. Ali (#5)"
        }

        return [
            'data'    => $result,
            'doctors' => $doctorsMap,
        ];
    }
}
