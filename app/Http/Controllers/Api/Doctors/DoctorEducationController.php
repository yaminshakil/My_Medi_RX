<?php

namespace App\Http\Controllers\Api\Doctors;

use App\Http\Controllers\Controller;
use App\Http\Requests\Doctor\CreateEducationRequest;
use App\Http\Requests\Doctor\UpdateEducationRequest;
use App\Services\ApiResponseService;
use App\Services\Doctors\DoctorEducationService;
use Illuminate\Http\Request;

class DoctorEducationController extends Controller
{
    protected $educationService;

    public function __construct(DoctorEducationService $educationService)
    {
        $this->educationService = $educationService;
    }

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        return ApiResponseService::success(
            $this->educationService->listByDoctor($this->ownDoctorId($request)),
            'Education retrieved successfully.'
        );
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(CreateEducationRequest $request)
    {
        $request->validated();

        $doctorId = $this->ownDoctorId($request);

        $doctorData = $this->educationService->createForDoctor($doctorId, $request->only([
            'degree', 'institute', 'year', 'country',
        ]));

        return ApiResponseService::success($doctorData, 'Education added successfully.');
    }

    /**
     * Display the specified resource.
     */
    public function show(Request $request, string $id)
    {
        return ApiResponseService::success(
            $this->educationService->findForDoctor($this->ownDoctorId($request), (int) $id),
            'Education retrieved successfully.'
        );
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateEducationRequest $request, string $id)
    {
        $request->validated();

        $doctorData = $this->educationService->update($this->ownDoctorId($request), $id, $request->only([
            'degree', 'institute', 'year', 'country',
        ]));

        $doctorData = $this->educationService->listByDoctor($this->ownDoctorId($request));

        return ApiResponseService::success($doctorData, 'Education updated successfully.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, string $id)
    {
        $doctorData = $this->educationService->delete($this->ownDoctorId($request), $id);

        return ApiResponseService::success($doctorData, 'Education deleted successfully.');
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
