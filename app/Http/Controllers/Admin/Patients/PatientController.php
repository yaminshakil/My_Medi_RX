<?php

namespace App\Http\Controllers\Admin\Patients;

use App\Enums\PatientDocumentCategory;
use App\Http\Controllers\Controller;
use App\Http\Requests\Patients\CreatePatientRequest;
use App\Http\Requests\Patients\UpdatePatientRequest;
use App\Models\Appointment;
use App\Models\ClinicalNote;
use App\Models\Patient;
use App\Models\PatientDocument;
use App\Models\PatientMedicalHistory;
use App\Models\Setting;
use App\Services\Patients\PatientActivationService;
use App\Services\Patients\PatientService;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class PatientController extends Controller
{
    protected $patientService;

    public function __construct(PatientService $patientService)
    {
        $this->patientService = $patientService;
    }

    public function index(Request $request)
    {
        $recordsPerPage = Setting::getValue('records_per_page', 10);

        if ($request->filled('search')) {
            $search = $request->search;
        } else {
            $search = null;
        }

        // Sorting
        $sortBy = $request->input('sort_by', 'created_at');
        $sortDirection = $request->input('sort_direction', 'desc');

        $perPage = $request->input('per_page', $recordsPerPage); // default 10

        $patients = $this->patientService->all($search, $sortBy, $sortDirection, $perPage, $request->only(['gender', 'blood_group']));

        $patients->getCollection()->transform(fn ($patient) => [
            'id'             => $patient->id,
            'name'           => $patient->name,
            'phone'          => $patient->phone,
            'patient_number' => $patient->patient_number,
            'gender'         => ucfirst(strtolower($patient->gender)),
            'address'        => $patient->address,
            'city'           => $patient->city,
            'vitals'         => $patient->vitals()->latest()->take(1)->get(),
            'prescriptions'  => $patient->prescriptions,
            'created_at'     => $patient->created_at->format('Y-m-d'),
            'can_edit'       => Gate::allows('change', $patient),
            'can_delete'     => Gate::allows('remove', $patient),
        ]);

        return Inertia::render('Admin/Patients/Index', [
            'patients' => $patients,
            'filters'  => $request->only(['search', 'per_page', 'sort_by', 'sort_direction', 'gender', 'blood_group']),
            'canAdd'   => Gate::allows('register', Patient::class),
        ]);
    }

    public function create()
    {
        return Inertia::render('Admin/Patients/Create');
    }

    public function store(CreatePatientRequest $request)
    {
        $data = $request->validated();

        $this->patientService->create($data);

        return redirect()->route('patients.index')->with('success', 'Patient created successfully');
    }

    public function show(Request $request, int $id, PatientActivationService $activation): Response
    {
        $patient = $this->patientService->find($id);
        abort_if($patient === null, 404);
        $patient->load([
            'profile_image',
            'vitals' => fn (HasMany $query) => $query->latest()->limit(5),
            'prescriptions.doctor:id,name',
            'prescriptions.medications.medicine:id,brand_name,generic_name,strength,type',
        ]);

        return Inertia::render('Admin/Patients/Show', [
            'patient'    => $patient,
            'canEdit'    => Gate::allows('change', $patient),
            'invitation' => $activation->invitation($patient),
            'categories' => PatientDocumentCategory::options(),
            'history'    => $patient->medicalHistory()->latest('id')->get()->map(fn (PatientMedicalHistory $entry): array => [
                'id'       => $entry->id,
                'category' => $entry->category->value,
                'title'    => $entry->title,
                'status'   => $entry->status,
                'severity' => $entry->severity,
                'since'    => $entry->since_year,
                'notes'    => $entry->notes,
            ]),
            'reports' => $patient->documents()->with('hospital:id,hospital_name')->latest('id')->get()->map(fn (PatientDocument $document): array => [
                'id'       => $document->id,
                'category' => $document->category->label(),
                'title'    => $document->title,
                'date'     => ($document->document_date ?? $document->created_at)->toDateString(),
                'hospital' => $document->hospital?->hospital_name,
                'notes'    => $document->notes,
            ]),
            'visits' => $patient->appointments()->with('doctor:id,name')->latest('appointment_date')->limit(30)->get()
                ->map(fn (Appointment $visit): array => [
                    'id'     => $visit->id,
                    'date'   => Carbon::parse($visit->appointment_date)->toDateString(),
                    'doctor' => $visit->doctor?->name,
                    'status' => $visit->status,
                ]),
            // Only the notes this doctor wrote; null for everyone who is not a doctor.
            'notes' => $request->user()->hasRole('Doctor')
                ? ClinicalNote::query()
                    ->where('doctor_id', $request->user()->id)
                    ->where('patient_id', $patient->id)
                    ->latest('id')
                    ->get(['id', 'note', 'is_flagged', 'follow_up_on', 'created_at'])
                : null,
        ]);
    }

    public function edit($id)
    {
        $patient = $this->mayChange((int) $id);
        $patient->load('user');

        return Inertia::render('Admin/Patients/Edit', [
            'patient' => $patient,
        ]);
    }

    public function update(UpdatePatientRequest $request, $id)
    {
        $this->mayChange((int) $id);
        $this->patientService->update($id, $request->validated());

        return redirect()->route('patients.index')->with('success', 'Patient updated successfully');
    }

    public function destroy($id)
    {
        $patient = $this->patientService->find((int) $id);
        abort_if($patient === null, 404);
        abort_unless(Gate::allows('remove', $patient), 403, 'Only an administrator can delete a patient.');

        $this->patientService->delete($id);

        return redirect()->route('patients.index')->with('success', 'Patient deleted successfully');
    }

    private function mayChange(int $id): Patient
    {
        $patient = $this->patientService->find($id);
        abort_if($patient === null, 404);
        abort_unless(Gate::allows('change', $patient), 403, 'You can only change the details of patients you treat.');

        return $patient;
    }
}
