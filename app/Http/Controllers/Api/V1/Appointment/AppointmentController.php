<?php

namespace App\Http\Controllers\Api\V1\Appointment;

use App\Http\Controllers\Controller;
use App\Http\Requests\Eprescription\CreateAppointmentRequest;
use App\Http\Requests\Eprescription\UpdateAppointmentRequest;
use App\Models\Appointment;
use App\Models\DoctorAssistant;
use App\Models\Patient;
use App\Models\Setting;
use App\Models\User;
use App\Services\ApiResponseService;
use App\Services\Eprescriptions\AppointmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Throwable;

class AppointmentController extends Controller
{
    protected $appointmentService;

    protected $user;

    protected $doctor_id;

    protected $patient_id;

    public function __construct(AppointmentService $appointmentService)
    {
        $this->appointmentService = $appointmentService;
        $this->user = Auth::user();

        if ($this->user->hasRole('Doctor')) {
            $this->doctor_id = $this->user->id;
        } elseif ($this->user->hasRole('Assistant')) {
            $this->doctor_id = $this->user->doctor_assistant->doctor_id;
        } elseif ($this->user->hasRole('Patient')) {
            $this->patient_id = $this->user?->patient?->id;
        }
    }

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'search'         => ['nullable', 'string', 'max:100'],
            'status'         => ['nullable', 'in:pending,confirmed,completed,cancelled'],
            'date'           => ['nullable', 'date'],
            'per_page'       => ['nullable', 'integer', 'between:1,100'],
            'sort_by'        => ['nullable', 'in:appointment_number,name,appointment_date,appointment_time,status,city,created_at'],
            'sort_direction' => ['nullable', 'in:asc,desc'],
        ]);

        return ApiResponseService::success($this->appointmentService->paginate(
            $filters['search'] ?? null,
            (int) ($filters['per_page'] ?? Setting::getValue('records_per_page', 10)),
            $filters['sort_by'] ?? 'created_at',
            $filters['sort_direction'] ?? 'desc',
            $filters['date'] ?? null,
            $filters['status'] ?? null,
        ), 'Appointments retrieved successfully!');
    }

    /**
     * Show the form for creating a new resource.
     */
    public function avalableTimeline($doctor_id, $chamber_id = null)
    {
        // If user is Doctor
        if ($this->user->hasRole('Doctor')) {
            $doctor_id = $this->user->id;
        } elseif ($this->user->hasRole('Assistant')) {
            $doctor_id = DoctorAssistant::where('user_id', $this->user->id)
                ->value('doctor_id');
        }

        $doctor = User::with('chamber')->findOrFail($doctor_id);

        // Fetch booked appointments for this doctor
        $appointments = Appointment::where('doctor_id', $doctor_id)
            ->get(['chamber_id', 'appointment_date', 'appointment_time']);
        $appointments = $appointments->map(function ($appointment) {
            return [
                'chamber_id'       => $appointment->chamber_id,
                'appointment_date' => $appointment->appointment_date->format('Y-m-d'),
                'appointment_time' => $appointment->appointment_time?->format('H:i:s'),
            ];
        });

        $patients = Patient::query()->treatedBy((int) $doctor_id)->orderBy('name')->get();
        $patients = $patients->map(function ($patient) {
            return [
                'id'             => $patient->id,
                'patient_number' => $patient->patient_number,
                'name'           => $patient->name,
                'mobile'         => $patient->phone,
                'email'          => $patient->email,
                'gender'         => $patient->gender,
                'blood_group'    => $patient->blood_group,
            ];
        });

        $schedules = $doctor->chamber->schedules ?? null;

        if ($this->user->hasRole('Doctor') || $this->user->hasRole('Assistant')) {
            $schedules = $doctor->chamber->schedules ?? null;

            $chamber = $doctor->chamber
                        ? [
                            'id'      => $doctor->chamber->id,
                            'name'    => $doctor->chamber->name,
                            'address' => $doctor->chamber->address,
                            'city'    => $doctor->chamber->city,
                        ]
                        : null;
            $doctor->makeHidden('chamber');
            $appointmentData = [
                'doctor'       => $doctor,
                'schedules'    => $schedules,
                'chamber'      => $chamber,
                'patients'     => $patients,
                'appointments' => $appointments,
            ];

            return ApiResponseService::success(
                $appointmentData,
                'Patients retrieved successfully!'
            );
        } elseif ($this->user->hasRole('Patient')) {
            if ($chamber_id) {
                $doctor = User::with([
                    'chamber' => function ($query) use ($chamber_id) {
                        $query->where('id', $chamber_id);
                    },
                ])->findOrFail($doctor_id);
            }

            $patients = Patient::where('user_id', Auth::user()->id)->get();
            $patients = $patients->map(function ($patient) {
                return [
                    'id'             => $patient->id,
                    'patient_number' => $patient->patient_number,
                    'name'           => $patient->name,
                    'mobile'         => $patient->phone,
                    'email'          => $patient->email,
                    'gender'         => $patient->gender,
                    'blood_group'    => $patient->blood_group,
                    'relationship'   => $patient->relationship,
                ];
            });

            $schedules = $doctor->chamber->schedules ?? null;

            $chamber = $doctor->chamber
                        ? [
                            'id'      => $doctor->chamber->id,
                            'name'    => $doctor->chamber->name,
                            'address' => $doctor->chamber->address,
                            'city'    => $doctor->chamber->city,
                        ]
                        : null;
            $doctor->makeHidden('chamber');

            $appointmentData = [
                'doctor'       => $doctor,
                'chamber'      => $chamber,
                'schedules'    => $schedules,
                'patient_id'   => $patients->first()['id'] ?? null,
                'patients'     => $patients,
                'appointments' => $appointments,
            ];

            return ApiResponseService::success(
                $appointmentData,
                'Patients retrieved successfully!'
            );
        }
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(CreateAppointmentRequest $request)
    {
        Gate::authorize('access', [Patient::class, Patient::find($request->validated('patient_id'))]);

        $appointment = $this->appointmentService->create($request->validated());

        try {
            $this->appointmentService->appointmentMail($appointment, 'appointment_confirmation');
        } catch (Throwable $exception) {
            // The booking stands even when its email cannot be sent.
            report($exception);
        }

        return ApiResponseService::success(
            $this->details($appointment),
            'Appointments booked successfully!'
        );
    }

    /**
     * Display the specified resource.
     */
    public function show(Appointment $appointment): JsonResponse
    {
        $this->authorizeAppointment($appointment);

        return ApiResponseService::success(
            $this->details($appointment->load(['doctor:id,name', 'patient', 'chamber'])),
            'Appointment retrieved successfully!'
        );
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateAppointmentRequest $request, string $id)
    {
        $data = $request->validated();
        Gate::authorize('access', [Patient::class, Appointment::findOrFail($id)->patient]);
        Gate::authorize('access', [Patient::class, Patient::find($data['patient_id'])]);

        $this->appointmentService->update($data, $id);

        $appointmentData = $this->appointmentService->find($id);

        return ApiResponseService::success(
            $this->details($appointmentData),
            'Appointments updated successfully!'
        );
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Appointment $appointment): JsonResponse
    {
        $this->authorizeAppointment($appointment);

        $this->appointmentService->delete($appointment->id);

        return ApiResponseService::success([], 'Appointment deleted successfully!');
    }

    /**
     * The day and time as booked: a UTC timestamp of midnight in Dhaka falls on the day before.
     *
     * @return array<string, mixed>
     */
    private function details(Appointment $appointment): array
    {
        return [
            ...$appointment->toArray(),
            'appointment_date' => $appointment->appointment_date->toDateString(),
            'appointment_time' => $appointment->appointment_time?->format('g:i A'),
        ];
    }

    /**
     * Patients reach their own appointments, doctors and assistants those of their own practice.
     */
    private function authorizeAppointment(Appointment $appointment): void
    {
        Gate::authorize('access', [Patient::class, $appointment->patient]);
        abort_if($this->doctor_id !== null && (int) $appointment->doctor_id !== (int) $this->doctor_id, 403, 'This appointment is with another doctor.');
    }
}
