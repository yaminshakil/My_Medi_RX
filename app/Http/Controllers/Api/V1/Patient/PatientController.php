<?php

namespace App\Http\Controllers\Api\V1\Patient;

use App\Http\Controllers\Controller;
use App\Http\Requests\Patients\CreatePatientProfileRequest;
use App\Http\Requests\Patients\UpdatePatientProfileRequest;
use App\Http\Resources\Patients\PatientCollection;
use App\Http\Resources\Patients\PatientResource;
use App\Models\Patient;
use App\Models\Setting;
use App\Services\ApiResponseService;
use App\Services\Patients\PatientProfileService;
use App\Services\Patients\PatientService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class PatientController extends Controller
{
    protected $patients;

    protected $patientService;

    public function __construct(
        PatientProfileService $patients,
        PatientService $patientService
    ) {
        $this->patients = $patients;
        $this->patientService = $patientService;
    }

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $recordsPerPage = Setting::getValue('records_per_page', 10);

        $search = $request->filled('search') ? $request->search : null;
        $sortBy = $request->input('sort_by', 'created_at');
        $sortDirection = $request->input('sort_direction', 'desc');
        $perPage = $request->input('per_page', $recordsPerPage);

        // Pass Eloquent collection/paginator directly
        $patients = $this->patientService->all($search, $sortBy, $sortDirection, $perPage);

        return ApiResponseService::success(
            new PatientCollection($patients),
            'Patients retrieved successfully!',
            page: $patients,
        );
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(CreatePatientProfileRequest $request)
    {
        if (! Gate::allows('register', Patient::class)) {
            return ApiResponseService::error('Doctors cannot add patients. Please search for the patient by mobile number.', [], 403);
        }

        $data = $request->validated();

        $patientData = $this->patients->create($data);

        return ApiResponseService::success(new PatientResource($patientData), 'Patient Profile created successfully!');
    }

    /**
     * Display the specified resource.
     */
    public function show(Request $request, string $id)
    {
        $patientData = $this->patients->find($id);

        if (! $patientData) {
            return ApiResponseService::error('Patient not found', [], 404);
        }

        if (! Gate::allows('access', $patientData)) {
            return ApiResponseService::error('You are not allowed to view this patient.', [], 403);
        }

        return ApiResponseService::success(new PatientResource($patientData), 'Patient Profile retrieved successfully!');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdatePatientProfileRequest $request, string $id)
    {
        $existingPatient = $this->patients->find($id);

        if ($existingPatient && ! Gate::allows('change', $existingPatient)) {
            return ApiResponseService::error('You are not allowed to update this patient.', [], 403);
        }

        $data = $request->validated();

        $patientUpdated = $this->patients->update($id, $data);

        if (! $patientUpdated) {
            return ApiResponseService::error('Patient Profile not found', [], 404);
        }

        $patientData = $this->patients->find($id);

        return ApiResponseService::success(new PatientResource($patientData), 'Patient Profile updated successfully!');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        $patient = $this->patients->find($id);

        if (! $patient) {
            return ApiResponseService::error('Patient not found', [], 404);
        }

        if (! Gate::allows('remove', $patient)) {
            return ApiResponseService::error('Only an administrator can delete a patient.', [], 403);
        }

        $this->patients->delete($id);

        return ApiResponseService::success([], 'Patient Profile deleted successfully!');
    }
}
