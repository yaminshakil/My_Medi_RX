<?php

namespace App\Http\Controllers\Api\Doctors;

use App\Http\Controllers\Controller;
use App\Http\Requests\Doctor\CreateExperienceRequest;
use App\Http\Requests\Doctor\UpdateExperienceRequest;
use App\Services\ApiResponseService;
use App\Services\Doctors\DoctorExperienceService;
use Illuminate\Http\Request;

class DoctorExperienceController extends Controller
{
    protected $experienceService;

    public function __construct(DoctorExperienceService $experienceService)
    {
        $this->experienceService = $experienceService;
    }

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        return ApiResponseService::success(
            $this->experienceService->listByDoctor($this->ownDoctorId($request)),
            'Experience retrieved successfully.'
        );
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(CreateExperienceRequest $request)
    {
        $data = $request->validated();

        $doctorId = $this->ownDoctorId($request);

        $doctorData = $this->experienceService->createForDoctor($doctorId, $data);

        return ApiResponseService::success($doctorData, 'Experience added successfully.');
    }

    /**
     * Display the specified resource.
     */
    public function show(Request $request, string $id)
    {
        return ApiResponseService::success(
            $this->experienceService->findForDoctor($this->ownDoctorId($request), (int) $id),
            'Experience retrieved successfully.'
        );
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateExperienceRequest $request, string $id)
    {
        $data = $request->validated();

        $this->experienceService->update($this->ownDoctorId($request), $id, $data);

        return ApiResponseService::success([], 'Experience updated successfully.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, string $id)
    {
        $this->experienceService->delete($this->ownDoctorId($request), $id);

        return ApiResponseService::success([], 'Experience deleted successfully.');
    }

    /**
     * Doctors only ever change their own profile, whatever doctor_id the request carries.
     */
    private function ownDoctorId(Request $request): int
    {
        $doctorId = $request->user()->doctor?->id;
        abort_if($doctorId === null, 404, 'Please complete your doctor profile first.');

        return $doctorId;
    }
}
