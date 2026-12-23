<?php

namespace App\Http\Controllers\Admin\Hospitals;

use App\Http\Controllers\Controller;
use App\Http\Requests\Hospital\StorePatientDocumentRequest;
use App\Models\Hospital;
use App\Models\Patient;
use App\Models\Prescription;
use App\Services\Hospitals\CurrentHospital;
use App\Services\Hospitals\HospitalPatients;
use App\Services\Hospitals\MedicalHistoryService;
use App\Services\Hospitals\PatientRecordService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PatientRecordController extends Controller
{
    public function __construct(
        private CurrentHospital $currentHospital,
        private HospitalPatients $hospitalPatients,
        private PatientRecordService $records,
        private MedicalHistoryService $history,
    ) {}

    public function index(Request $request): Response
    {
        $request->validate(['search' => ['nullable', 'string', 'max:100']]);
        $hospital = $this->hospital($request);
        $search = trim($request->string('search')->toString());

        $patients = $hospital
            ? $this->hospitalPatients->search($hospital, $search)
                ->withCount([
                    'documents'          => fn ($query) => $query->where('hospital_id', $hospital->id),
                    'dischargeSummaries' => fn ($query) => $query->where('hospital_id', $hospital->id),
                ])
                ->orderBy('name')
                ->paginate(20, ['id', 'uuid', 'name', 'patient_number', 'phone', 'gender', 'date_of_birth', 'blood_group'])
                ->withQueryString()
                ->through(fn (Patient $patient): array => [
                    'uuid'            => $patient->uuid,
                    'name'            => $patient->name,
                    'patient_number'  => $patient->patient_number,
                    'phone'           => $patient->phone,
                    'gender'          => $patient->gender ? ucfirst($patient->gender) : null,
                    'age'             => $patient->date_of_birth?->age,
                    'blood_group'     => $patient->blood_group,
                    'documents_count' => $patient->documents_count,
                    'summaries_count' => $patient->discharge_summaries_count,
                ])
            : null;

        return Inertia::render('Admin/Hospitals/PatientRecords/Index', [
            'hospital'  => $hospital?->only(['id', 'hospital_name']),
            'hospitals' => $this->hospitalChoices($request),
            'filters'   => ['search' => $search],
            'patients'  => $patients,
        ]);
    }

    public function show(Request $request, Patient $patient): Response
    {
        $hospital = $this->openRecord($request, $patient);

        return Inertia::render('Admin/Hospitals/PatientRecords/Show', [
            ...$this->records->record($hospital, $patient),
            'history'        => $this->history->forRecord($hospital, $patient),
            'historyOptions' => $this->history->formOptions(),
            // Nurses add to a record; discharge summaries and removing things stay with the hospital.
            'canManage'     => $request->user()->hasAnyRole(['Admin', 'Hospital']),
            'hospital'      => $hospital->only(['id', 'hospital_name']),
            'hospitalQuery' => $this->hospitalQuery($request, $hospital),
            'categories'    => $this->records->categoryOptions(),
            'maxUploadMb'   => intdiv(StorePatientDocumentRequest::MAX_FILE_KILOBYTES, 1024),
        ]);
    }

    /**
     * A prescription written at one of the hospital's chambers, in its printable layout.
     */
    public function prescription(Request $request, Patient $patient, Prescription $prescription): View
    {
        $hospital = $this->openRecord($request, $patient);

        abort_unless(
            $prescription->patient_id === $patient->id
                && $hospital->chambers()->whereKey($prescription->chamber_id)->exists(),
            404,
        );

        $prescription->load(['patient', 'doctor', 'vitals', 'medications', 'medications.medicines']);

        return view('eprescriptions.pdf', compact('prescription'));
    }

    /**
     * Resolves the hospital and checks its staff may open this patient's record.
     */
    private function openRecord(Request $request, Patient $patient): Hospital
    {
        $hospital = $this->hospital($request);
        abort_if($hospital === null, 404);
        abort_unless($this->records->canOpen($hospital, $patient, $request->input('lookup')), 404);

        return $hospital;
    }

    private function hospital(Request $request): ?Hospital
    {
        return $this->currentHospital->resolve(
            $request->user(),
            $request->filled('hospital_id') ? $request->integer('hospital_id') : null,
        );
    }

    /**
     * The query parameters every link and form on the record page must carry.
     *
     * @return array<string, int|string>
     */
    private function hospitalQuery(Request $request, Hospital $hospital): array
    {
        return array_filter([
            'hospital_id' => $request->user()->hasRole('Admin') ? $hospital->id : null,
            'lookup'      => $request->input('lookup'),
        ]);
    }

    /**
     * @return array<int, array{id: int, hospital_name: string}>
     */
    private function hospitalChoices(Request $request): array
    {
        return $request->user()->hasRole('Admin')
            ? Hospital::query()->orderBy('hospital_name')->get(['id', 'hospital_name'])->toArray()
            : [];
    }
}
