<?php

namespace App\Http\Controllers\Api\V1\Patient;

use App\Http\Controllers\Controller;
use App\Models\MedicationLog;
use App\Services\Patients\MedicationDayDetailsService;
use App\Services\Patients\MedicationHeatmapService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class PatientDashboardController extends Controller
{
    public function __construct(
        protected MedicationHeatmapService $heatmapService
    ) {}

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $user = $request->user();

        // Use the existing User -> Patient relationship.
        $patient = $user->patient;

        if (! $patient) {
            return response()->json([
                'success'    => false,
                'statusCode' => 404,
                'message'    => 'Patient profile not found',
                'data'       => null,
            ], 404);
        }

        $now = now();

        $greeting = match (true) {
            $now->hour < 12 => 'Good morning',
            $now->hour < 17 => 'Good afternoon',
            default         => 'Good evening',
        };

        // Use the existing Patient -> Prescription relationship.
        $prescriptions = $patient?->prescriptions();

        $activePrescriptions = (clone $prescriptions)
            ->where('status', 'issued')
            ->count();

        // Use the existing Patient -> Appointment relationship.
        $upcomingAppointments = $patient->appointments()
            ->whereDate('appointment_date', '>=', $now->toDateString())
            ->where('status', '!=', 'completed')
            ->count();
        $patient->medicationLogs()->overdue()->update(['status' => 'missed']);

        $today = $patient->medicationLogs()
            ->with('medication')
            ->whereDate('scheduled_at', $now->toDateString())
            ->orderBy('scheduled_at')
            ->get();

        $finished = $patient->medicationLogs()
            ->whereBetween('scheduled_at', [$now->copy()->subDays(29)->startOfDay(), $now->copy()->endOfDay()])
            ->dueOrTaken()
            ->whereIn('status', ['taken', 'missed'])
            ->toBase()
            ->pluck('status');

        $adherenceRate = $finished->isEmpty()
            ? 0.0
            : round($finished->filter(fn (string $status): bool => $status === 'taken')->count() / $finished->count() * 100, 1);

        return response()->json([
            'success'    => true,
            'statusCode' => 200,
            'message'    => 'Dashboard data retrieved',

            'data' => [
                'patient' => [
                    'id'       => (string) $patient->id,
                    'name'     => $user->name ?? $patient->name,
                    'eamil'    => $user->email ?? $patient->email,
                    'healthId' => $patient->patient_number,
                    'greeting' => $greeting.', '
                        .($user->name ?? $patient->name),
                ],

                // Share of finished doses taken in the last 30 days.
                'adherenceRate' => $adherenceRate,

                'todayMedsSummary' => [
                    'total'   => $today->count(),
                    'taken'   => $today->where('status', 'taken')->count(),
                    'pending' => $today->whereIn('status', ['upcoming', 'snoozed'])->count(),
                ],

                // The id is the one the taken, skip and snooze actions expect.
                'todayMedications' => $today->map(fn (MedicationLog $dose): array => [
                    'id'           => (string) $dose->id,
                    'name'         => $dose->medication?->medicine_name,
                    'dosage'       => trim(($dose->medication?->dosage ?? '').' '.($dose->medication?->strength ?? '')),
                    'time'         => $dose->scheduled_at->format('h:i A'),
                    'status'       => $dose->status,
                    'isTaken'      => $dose->status === 'taken',
                    'instructions' => $dose->medication?->instructions,
                ])->values(),

                'quickStats' => [
                    'activePrescriptions'  => $activePrescriptions,
                    'upcomingAppointments' => $upcomingAppointments,

                    'pendingVaccinations' => $patient->vaccinationRecords()
                        ->where('status', 'scheduled')
                        ->whereNull('administered_at')
                        ->count(),
                ],
            ],
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        //
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        //
    }

    public function heatmap(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'month' => ['required', 'integer', 'between:1,12'],
            'year'  => ['required', 'integer', 'between:2000,2100'],
        ]);

        $patient = $request->user()?->patient;

        if (! $patient) {
            return response()->json([
                'success'    => false,
                'statusCode' => 404,
                'message'    => 'Patient profile not found',
                'data'       => null,
            ], 404);
        }

        $data = $this->heatmapService->getMonthlyHeatmap(
            $patient,
            (int) $validated['month'],
            (int) $validated['year']
        );

        return response()->json([
            'success'    => true,
            'statusCode' => 200,
            'message'    => 'Monthly heatmap retrieved',
            'data'       => $data,
        ]);
    }

    public function dayDetails(
        Request $request,
        MedicationDayDetailsService $service
    ) {
        $validator = Validator::make($request->all(), [
            'date' => ['required', 'date_format:Y-m-d'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success'    => false,
                'statusCode' => 422,
                'message'    => 'Invalid date. Use YYYY-MM-DD format.',
                'errors'     => $validator->errors(),
                'data'       => null,
            ], 422);
        }

        $patient = $request->user()?->patient;

        if (! $patient) {
            return response()->json([
                'success'    => false,
                'statusCode' => 404,
                'message'    => 'Patient profile not found',
                'data'       => null,
            ], 404);
        }

        $data = $service->getDayDetails(
            $patient->id,
            $request->input('date')
        );

        return response()->json([
            'success'    => true,
            'statusCode' => 200,
            'message'    => 'Day log details retrieved',
            'data'       => $data,
        ]);
    }
}
