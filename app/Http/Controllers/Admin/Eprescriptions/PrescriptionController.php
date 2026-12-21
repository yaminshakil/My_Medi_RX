<?php

namespace App\Http\Controllers\Admin\Eprescriptions;

use App\Http\Controllers\Controller;
use App\Http\Requests\Eprescription\CreateEprescriptionRequest;
use App\Models\Patient;
use App\Models\Prescription;
use App\Services\Eprescriptions\AppointmentService;
use App\Services\Eprescriptions\PrescriptionService;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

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

        $data = $this->prescriptionService->saveAndNewPrescription();

        return Inertia::render('Admin/Eprescriptions/Prescriptions/Create', $data);
    }

    public function store(CreateEprescriptionRequest $request)
    {
        abort_if($this->user->hasRole('Patient'), 403);

        $data = $request->validated();
        $prescription = $this->prescriptionService->store($data);

        return redirect()->route('patients.index')->with('prescription_id', $prescription->uuid);
    }

    public function edit($id)
    {
        abort_if($this->user->hasRole('Patient'), 403);

        return Inertia::render('Admin/Eprescriptions/Prescriptions/EditPrescription', [
            'prescription' => $this->prescriptionService->find($id),
        ]);
    }

    public function destroy($id)
    {
        Gate::authorize('access', [Patient::class, Prescription::findOrFail($id)->patient]);

        $this->prescriptionService->delete($id);

        return redirect()->route('prescriptions.index')->with('success', 'Prescription deleted.');
    }

    public function downloadPdf($uuid)
    {
        // Load prescription with related patient, doctor, etc.
        $prescription = Prescription::with(['patient', 'doctor', 'vitals', 'medications', 'medications.medicines'])
            ->where('uuid', $uuid)->firstOrFail();
        Gate::authorize('access', [Patient::class, $prescription->patient]);

        return view('eprescriptions.pdf', compact('prescription'));
    }

    public function getAllMedicine()
    {
        $data = $this->prescriptionService->getAllMedicine();

        return $data;
    }

    public function followup($id, $appointment_id)
    {
        return Inertia::render('Admin/Eprescriptions/Prescriptions/EditPrescription', [
            'prescription'   => $this->prescriptionService->find($id),
            'appointment_id' => $appointment_id,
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

        return redirect()->route('prescriptions.saveandnew')->with('uuid', $prescription->uuid)->with('is_followup', $prescription->is_followup);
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
