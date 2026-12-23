<?php

namespace App\Http\Controllers\Admin\Hospitals;

use App\Enums\QueueTokenStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Hospital\HospitalAppointmentRequest;
use App\Models\Appointment;
use App\Models\DoctorChamber;
use App\Models\Hospital;
use App\Models\Patient;
use App\Models\QueueToken;
use App\Services\Auth\LoginIdentity;
use App\Services\Eprescriptions\AppointmentBookingRules;
use App\Services\Eprescriptions\AppointmentService;
use App\Services\Hospitals\CurrentHospital;
use App\Services\Hospitals\HospitalPatients;
use App\Services\Patients\PatientActivationService;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Booking and tracking of appointments at the hospital's own chambers. */
class HospitalAppointmentController extends Controller
{
    /**
     * What a status may change to. A completed visit is final.
     */
    private const NEXT = [
        'pending'   => ['confirmed', 'completed', 'cancelled', 'absent'],
        'confirmed' => ['completed', 'cancelled', 'absent'],
        'absent'    => ['confirmed', 'completed'],
        'cancelled' => ['confirmed'],
        'completed' => [],
    ];

    public function __construct(
        private readonly CurrentHospital $currentHospital,
        private readonly HospitalPatients $hospitalPatients,
        private readonly AppointmentBookingRules $rules,
        private readonly AppointmentService $appointments,
    ) {}

    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'hospital_id' => ['nullable', 'integer'],
            'view'        => ['nullable', 'in:day,upcoming,past'],
            'date'        => ['nullable', 'date_format:Y-m-d'],
            'status'      => ['nullable', Rule::in(array_keys(self::NEXT))],
            'doctor_id'   => ['nullable', 'integer'],
            'search'      => ['nullable', 'string', 'max:100'],
        ]);
        $hospital = $this->currentHospital->fromRequest($request);
        $view = $filters['view'] ?? 'day';
        $date = $filters['date'] ?? today()->toDateString();

        $items = $hospital === null ? null : Appointment::query()
            ->whereIn('chamber_id', $hospital->chambers()->select('id'))
            ->when($view === 'day', fn ($query) => $query->whereDate('appointment_date', $date))
            ->when($view === 'upcoming', fn ($query) => $query->whereDate('appointment_date', '>', today()))
            ->when($view === 'past', fn ($query) => $query->whereDate('appointment_date', '<', today()))
            ->when($filters['status'] ?? null, fn ($query, string $status) => $query->where('status', $status))
            ->when($filters['doctor_id'] ?? null, fn ($query, int|string $doctor) => $query->where('doctor_id', $doctor))
            ->when($filters['search'] ?? null, fn ($query, string $term) => $query->where(fn ($match) => $match
                ->where('appointment_number', 'like', "%{$term}%")
                ->orWhereHas('patient', fn ($patient) => $patient
                    ->where('name', 'like', "%{$term}%")
                    ->orWhere('phone', 'like', "%{$term}%"))))
            ->with(['patient:id,uuid,name,phone,patient_number', 'doctor:id,name'])
            ->orderBy('appointment_date', $view === 'past' ? 'desc' : 'asc')
            ->orderBy('appointment_time')
            ->paginate(25)
            ->withQueryString();

        $inQueue = $items === null ? collect() : $this->activeTokens($items->pluck('id')->all())->pluck('appointment_id')->flip();

        return Inertia::render('Admin/Hospitals/Appointments/Index', [
            'hospital'     => $hospital?->only(['id', 'hospital_name']),
            'hospitals'    => $this->currentHospital->choices($request->user()),
            'filters'      => [...$filters, 'view' => $view, 'date' => $date],
            'canExport'    => $request->user()->hasAnyRole(['Admin', 'Hospital']),
            'today'        => today()->toDateString(),
            'chambers'     => $hospital ? $this->chambers($hospital) : [],
            'appointments' => $items?->through(fn (Appointment $appointment): array => [
                'id'         => $appointment->id,
                'number'     => $appointment->appointment_number,
                'date'       => $appointment->appointment_date->toDateString(),
                'time'       => $appointment->appointment_time?->format('g:i A'),
                'status'     => $appointment->status,
                'notes'      => $appointment->notes,
                'chamber_id' => $appointment->chamber_id,
                'doctor'     => $appointment->doctor?->name,
                'patient'    => $appointment->patient?->only(['uuid', 'name', 'phone', 'patient_number']),
                // While a patient holds a token, the queue decides what happens next.
                'in_queue' => $inQueue->has($appointment->id),
                'next'     => $inQueue->has($appointment->id) ? [] : $this->nextStatuses($appointment),
            ]),
        ]);
    }

    public function slots(Request $request): JsonResponse
    {
        $data = $request->validate([
            'hospital_id' => ['nullable', 'integer'],
            'chamber_id'  => ['required', 'integer'],
            'date'        => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'ignore'      => ['nullable', 'integer'],
        ]);
        $hospital = $this->hospital($request);

        return response()->json($this->rules->slotsFor(
            $this->chamber($hospital, (int) $data['chamber_id']),
            CarbonImmutable::parse($data['date']),
            isset($data['ignore']) ? $this->appointment($hospital, (int) $data['ignore']) : null,
        ));
    }

    public function patients(Request $request): JsonResponse
    {
        $data = $request->validate(['search' => ['required', 'string', 'min:3', 'max:100']], ['search.min' => 'Type at least 3 characters.']);

        return response()->json(['data' => $this->hospitalPatients->search($this->hospital($request), $data['search'])
            ->orderBy('name')
            ->limit(10)
            ->get(['uuid', 'name', 'patient_number', 'phone'])
            ->map->only(['uuid', 'name', 'patient_number', 'phone'])]);
    }

    /** Registers a person at the desk; the number is checked first so nobody gets two records by mistake. */
    public function register(Request $request, PatientActivationService $activation): JsonResponse
    {
        $this->hospital($request);
        $data = $request->validate([
            'name'  => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:20', function (string $attribute, mixed $value, Closure $fail): void {
                if (LoginIdentity::mobile(is_string($value) ? $value : null) === null) {
                    $fail('Enter an 11-digit mobile number, for example 01712345678.');
                }
            }],
            'gender'       => ['required', 'in:male,female,other'],
            'age'          => ['required', 'integer', 'between:0,130'],
            'email'        => ['nullable', 'email', 'max:255'],
            'is_different' => ['nullable', 'boolean'],
        ]);

        if (! ($data['is_different'] ?? false)) {
            $same = Patient::query()->where('phone', LoginIdentity::mobile($data['phone']))->limit(5)->get(['uuid', 'name', 'patient_number', 'phone']);

            if ($same->isNotEmpty()) {
                return response()->json([
                    'message'  => 'This mobile number is already registered.',
                    'patients' => $same->map->only(['uuid', 'name', 'patient_number', 'phone']),
                ], 409);
            }
        }

        return response()->json([
            'patient' => $activation->register($data)->only(['uuid', 'name', 'patient_number', 'phone']),
        ], 201);
    }

    public function store(HospitalAppointmentRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $chamber = $this->chamber($this->hospital($request), (int) $data['chamber_id']);
        $this->ensureFree($chamber, $data);

        $appointment = $this->appointments->create([
            'chamber_id'       => $chamber->id,
            'doctor_id'        => $chamber->doctor_id,
            'patient_id'       => Patient::query()->where('uuid', $data['patient'])->value('id'),
            'appointment_date' => $data['appointment_date'],
            'appointment_time' => $data['appointment_time'],
            'notes'            => $data['notes'] ?? null,
            'fee'              => $chamber->fee,
            'status'           => 'confirmed',
        ]);

        return back()->with('success', "Appointment {$appointment->appointment_number} is booked and confirmed.");
    }

    public function update(HospitalAppointmentRequest $request, int $appointment): RedirectResponse
    {
        $appointment = $this->appointment($this->hospital($request), $appointment);
        $this->ensureNotInQueue($appointment);

        if (! in_array($appointment->status, ['pending', 'confirmed'], true)) {
            throw ValidationException::withMessages(['appointment' => "This appointment is {$appointment->status}, so it cannot be moved."]);
        }

        $data = $request->safe()->only(['appointment_date', 'appointment_time']);
        $this->ensureFree($appointment->chamber, $data, $appointment);
        $this->appointments->update($data, $appointment->id);

        return back()->with('success', 'Appointment moved to the new time.');
    }

    public function status(Request $request, int $appointment): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(array_keys(self::NEXT))]]);
        $appointment = $this->appointment($this->hospital($request), $appointment);
        $this->ensureNotInQueue($appointment);

        if (! in_array($data['status'], $this->nextStatuses($appointment), true)) {
            throw ValidationException::withMessages(['appointment' => "This appointment is {$appointment->status} and cannot be changed to {$data['status']}."]);
        }

        $this->appointments->update(['status' => $data['status']], $appointment->id);
        QueueToken::query()->where('appointment_id', $appointment->id)
            ->whereNotIn('status', [QueueTokenStatus::Completed, QueueTokenStatus::Cancelled])
            ->update(['status' => $data['status'] === 'completed' ? QueueTokenStatus::Completed : QueueTokenStatus::Cancelled]);

        return back()->with('success', "Appointment {$appointment->appointment_number}: {$data['status']}.");
    }

    /**
     * @return list<string>
     */
    private function nextStatuses(Appointment $appointment): array
    {
        $isFuture = $appointment->appointment_date->isAfter(today());
        $isPast = $appointment->appointment_date->isBefore(today());

        return array_values(array_filter(self::NEXT[$appointment->status] ?? [], fn (string $status): bool => match ($status) {
            'completed', 'absent' => ! $isFuture,
            'confirmed'           => ! $isPast,
            default               => true,
        }));
    }

    /**
     * @param  array{appointment_date: string, appointment_time: string}  $data
     */
    private function ensureFree(DoctorChamber $chamber, array $data, ?Appointment $moving = null): void
    {
        $day = $this->rules->slotsFor($chamber, CarbonImmutable::parse($data['appointment_date']), $moving);
        $slot = collect($day['slots'])->firstWhere('time', $data['appointment_time']);

        if ($day['closed'] !== null) {
            throw ValidationException::withMessages(['appointment_date' => $day['closed']]);
        }

        if (($slot['status'] ?? null) !== 'available') {
            throw ValidationException::withMessages(['appointment_time' => $slot['reason'] ?? 'Choose one of the listed times.']);
        }
    }

    private function ensureNotInQueue(Appointment $appointment): void
    {
        if ($this->activeTokens([$appointment->id])->exists()) {
            throw ValidationException::withMessages(['appointment' => 'This patient is checked in. Use the OPD queue to continue.']);
        }
    }

    /**
     * @param  list<int>  $appointmentIds
     */
    private function activeTokens(array $appointmentIds): Builder
    {
        return QueueToken::query()
            ->whereIn('appointment_id', $appointmentIds)
            // The queue of an earlier day is over; whoever was left in it is settled here.
            ->whereDate('queue_date', '>=', today())
            ->whereNotIn('status', [QueueTokenStatus::Completed, QueueTokenStatus::Cancelled]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function chambers(Hospital $hospital): array
    {
        return $hospital->chambers()
            ->whereNull('ended_at')
            ->with(['doctor:id,name', 'doctor.doctor:id,user_id,specialization'])
            ->get()
            ->filter(fn (DoctorChamber $chamber): bool => $chamber->doctor !== null)
            ->map(fn (DoctorChamber $chamber): array => [
                'id'             => $chamber->id,
                'doctor_id'      => $chamber->doctor_id,
                'doctor'         => $chamber->doctor->name,
                'specialization' => $chamber->doctor->doctor?->specialization,
                'fee'            => $chamber->fee,
            ])
            ->sortBy('doctor')
            ->values()
            ->all();
    }

    private function hospital(Request $request): Hospital
    {
        $hospital = $this->currentHospital->fromRequest($request);
        abort_if($hospital === null, 404);

        return $hospital;
    }

    private function chamber(Hospital $hospital, int $id): DoctorChamber
    {
        return $hospital->chambers()->findOrFail($id);
    }

    private function appointment(Hospital $hospital, int $id): Appointment
    {
        return Appointment::query()->whereIn('chamber_id', $hospital->chambers()->select('id'))->findOrFail($id);
    }
}
