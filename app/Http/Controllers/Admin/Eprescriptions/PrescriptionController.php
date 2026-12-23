<?php

namespace App\Http\Controllers\Admin\Eprescriptions;

use App\Http\Controllers\Controller;
use App\Http\Requests\Eprescription\CreateEprescriptionRequest;
use App\Models\Patient;
use App\Models\Prescription;
use App\Models\PrescriptionMedicine;
use App\Services\Doctors\SignatureService;
use App\Services\Eprescriptions\AppointmentService;
use App\Services\Eprescriptions\PrescriptionQrService;
use App\Services\Eprescriptions\PrescriptionService;
use App\Services\Patients\PatientActivationService;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class PrescriptionController extends Controller
{
    protected $prescriptionService;

    protected $appointmentService;

    protected $user;

    public function __construct(
        PrescriptionService $prescriptionService,
        AppointmentService $appointmentService
    ) {
        $this->prescriptionService = $prescriptionService;
        $this->appointmentService = $appointmentService;
        $this->user = Auth::user();
    }

    public function index(Request $request)
    {
        $filters = $request->only(['search', 'perPage', 'sort_by', 'sort_direction']);
        $perPage = $request->input('perPage', 10);

        $prescriptions = $this->prescriptionService->all($filters, $perPage);

        if ($this->user->hasRole('Patient')) {
            return Inertia::render('Admin/Eprescriptions/Prescriptions/PatientIndex', [
                'prescriptions' => $prescriptions,
                'filters'       => $request->only(['search', 'perPage', 'sort_by', 'sort_direction']),
            ]);
        } else {
            return Inertia::render('Admin/Eprescriptions/Prescriptions/Index', [
                'prescriptions' => $prescriptions,
                'filters'       => $request->only(['search', 'perPage', 'sort_by', 'sort_direction']),
            ]);
        }
    }

    public function create()
    {
        abort_if($this->user->hasRole('Patient'), 403);

        return $this->saveAndNewPrescription();
    }

    public function store(CreateEprescriptionRequest $request)
    {
        abort_if($this->user->hasRole('Patient'), 403);

        $data = $request->validated();
        $prescription = $this->prescriptionService->store($data);

        return redirect()->route('eprescription.summary', $prescription->uuid);
    }

    public function edit($id)
    {
        abort_if($this->user->hasRole('Patient'), 403);

        return $this->startFrom((int) $id);
    }

    /**
     * A prescription is part of the medical record, so patients can view and print it but never remove it.
     */
    public function destroy($id)
    {
        abort_unless(
            Gate::allows('deletePrescription', [Patient::class, Prescription::findOrFail($id)]),
            403,
            'Only the doctor who wrote this prescription can delete it.'
        );

        $this->prescriptionService->delete($id);

        return redirect()->route('prescriptions.index')->with('success', 'Prescription deleted.');
    }

    /**
     * What was just issued, with the code the patient scans to add it to their account.
     */
    public function summary(string $uuid, PrescriptionQrService $qrCodes, PatientActivationService $activation): Response
    {
        $prescription = Prescription::with(['patient', 'doctor:id,name', 'medications.medicine:id,brand_name,generic_name'])
            ->where('uuid', $uuid)->firstOrFail();
        $patient = $prescription->patient;

        return Inertia::render('Admin/Eprescriptions/Prescriptions/Summary', [
            'prescription' => [
                'uuid'             => $prescription->uuid,
                'number'           => $prescription->prescription_number,
                'status'           => $prescription->status,
                'issued_at'        => $prescription->created_at->toIso8601String(),
                'followup_date'    => $prescription->followup_date?->toDateString(),
                'diagnosis'        => $prescription->diagnosis,
                'instructions'     => $prescription->instructions,
                'follow_up_advice' => $prescription->follow_up_advice,
                'investigations'   => collect($prescription->investigations)->pluck('name')->filter()->values(),
                'doctor'           => $prescription->doctor?->name,
                'isSigned'         => $prescription->signature_path !== null,
                'medicines'        => $prescription->medications->map(fn (PrescriptionMedicine $medicine): array => [
                    'id'        => $medicine->id,
                    'name'      => $medicine->medicine?->brand_name,
                    'generic'   => $medicine->medicine?->generic_name,
                    'type'      => $medicine->type,
                    'strength'  => $medicine->strength,
                    'dosage'    => $medicine->dosage,
                    'meal_time' => $medicine->meal_time,
                    'duration'  => $medicine->duration,
                    'advice'    => $medicine->advice,
                ]),
            ],
            'patient' => [
                'id'     => $patient?->id,
                'name'   => $patient?->name,
                'number' => $patient?->patient_number,
            ],
            'qr'         => $prescription->status === 'issued' ? $qrCodes->generate($prescription)['qr_code'] : null,
            'invitation' => $patient ? $activation->invitation($patient) : null,
        ]);
    }

    public function downloadPdf($uuid, PrescriptionQrService $qrCodes, SignatureService $signatures)
    {
        // Load prescription with related patient, doctor, etc.
        $prescription = Prescription::with(['patient', 'doctor', 'vitals', 'medications', 'medications.medicines'])
            ->where('uuid', $uuid)->firstOrFail();
        Gate::authorize('viewPrescription', [Patient::class, $prescription]);

        return view('eprescriptions.pdf', [
            'prescription' => $prescription,
            'signature'    => $signatures->image($prescription->signature_path),
            'qrCode'       => $prescription->status === 'issued' ? $qrCodes->generate($prescription)['qr_code'] : null,
        ]);
    }

    public function getAllMedicine(Request $request)
    {
        $input = $request->validate(['search' => ['nullable', 'string', 'max:100']]);
        $data = $this->prescriptionService->getAllMedicine($input['search'] ?? null);

        return $data;
    }

    public function followup($id, $appointment_id)
    {
        return $this->startFrom((int) $id, (int) $appointment_id);
    }

    /**
     * A new prescription filled in from an earlier one, which itself stays as it was.
     */
    private function startFrom(int $id, ?int $appointmentId = null): Response
    {
        $previous = $this->prescriptionService->find($id)['data'];

        return Inertia::render('Admin/Eprescriptions/Prescriptions/Create', [
            ...$this->prescriptionService->saveAndNewPrescription(),
            'previous'       => $previous,
            'patient'        => $this->prescriptionService->searchPatients(null, $previous->patient_id)->first(),
            'appointment_id' => $appointmentId,
        ]);
    }

    public function saveAndNewPrescription()
    {
        $data = $this->prescriptionService->saveAndNewPrescription();

        return Inertia::render('Admin/Eprescriptions/Prescriptions/Create', $data);
    }

    public function saveAndNewPrescriptionCreate(CreateEprescriptionRequest $request)
    {
        $data = $request->validated();

        $prescription = $this->prescriptionService->store($data);

        return redirect()->route('eprescription.summary', $prescription->uuid);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function quickAppointment($patient_id)
    {
        try {
            $data = $this->appointmentService->quickAppointment($patient_id);
            $appointment = $this->appointmentService->create($data);
            $templateSlug = 'appointment_confirmation';
            $this->appointmentService->appointmentMail($appointment, $templateSlug);

            return redirect()->back()->with('patient_id', $patient_id);
        } catch (\Exception $e) {
            return back()->with('error', 'Doctor does not have a chamber.');
        }
    }

    /**
     * Patients matching a mobile number or name, or the one with the given id.
     */
    public function searchPatients(Request $request): Collection
    {
        $input = $request->validate([
            'search'     => ['nullable', 'string', 'max:50'],
            'patient_id' => ['nullable', 'integer'],
        ]);

        return $this->prescriptionService->searchPatients($input['search'] ?? null, $input['patient_id'] ?? null);
    }
}
