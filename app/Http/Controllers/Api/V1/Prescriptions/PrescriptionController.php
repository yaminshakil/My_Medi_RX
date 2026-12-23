<?php

namespace App\Http\Controllers\Api\V1\Prescriptions;

use App\Http\Controllers\Controller;
use App\Http\Requests\Eprescription\CreateEprescriptionRequest;
use App\Models\Patient;
use App\Models\Prescription;
use App\Models\Setting;
use App\Services\ApiResponseService;
use App\Services\Eprescriptions\PrescriptionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

class PrescriptionController extends Controller
{
    protected $prescriptionService;

    public function __construct(PrescriptionService $prescriptionService)
    {
        $this->prescriptionService = $prescriptionService;
    }

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $recordsPerPage = Setting::getValue('records_per_page', 10);
        $filters = $request->only(['search', 'perPage', 'sort_by', 'sort_direction']);
        $perPage = $request->input('perPage', $request->input('per_page', $recordsPerPage));
        $prescriptions = $this->prescriptionService->all($filters, $perPage);

        return ApiResponseService::success(
            $prescriptions,
            'Prescriptions retrieved successfully!'
        );
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(CreateEprescriptionRequest $request): JsonResponse
    {
        abort_unless($request->user()->hasRole('Doctor'), 403, 'Only a doctor can write a prescription.');

        $prescription = $this->prescriptionService->store($request->validated());

        return ApiResponseService::success(
            $this->prescriptionService->find($prescription->id),
            'Prescription created successfully!',
            Response::HTTP_CREATED
        );
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        Gate::authorize('access', [Patient::class, Prescription::findOrFail($id)->patient]);

        $prescription = $this->prescriptionService->find($id);

        return ApiResponseService::success(
            $prescription,
            'Prescription retrieved successfully!'
        );
    }

    /**
     * Finish or correct a draft. Once issued, a prescription stays as it was and a new one is written instead.
     */
    public function update(CreateEprescriptionRequest $request, string $id): JsonResponse
    {
        $prescription = Prescription::findOrFail($id);
        abort_unless($this->wrote($request, $prescription), 403, 'Only the doctor who wrote this prescription can change it.');

        $this->prescriptionService->update($prescription->id, $request->validated());

        return ApiResponseService::success(
            $this->prescriptionService->find($prescription->id),
            'Prescription updated successfully!'
        );
    }

    /**
     * A prescription is part of the medical record, so patients can never remove it.
     */
    public function destroy(Request $request, string $id): JsonResponse
    {
        $prescription = Prescription::findOrFail($id);
        abort_unless(
            Gate::allows('deletePrescription', [Patient::class, $prescription]),
            403,
            'Only the doctor who wrote this prescription can delete it.'
        );

        $this->prescriptionService->delete($prescription->id);

        return ApiResponseService::success([], 'Prescription deleted successfully!');
    }

    private function wrote(Request $request, Prescription $prescription): bool
    {
        return $request->user()->hasRole('Doctor') && (int) $prescription->doctor_id === (int) $request->user()->id;
    }

    public function getPrescriMedication($id)
    {
        Gate::authorize('access', [Patient::class, Prescription::findOrFail($id)->patient]);

        $medications = $this->prescriptionService->getPrescriMedication($id);

        return ApiResponseService::success(
            $medications,
            'Prescription retrieved successfully!'
        );
    }
}
