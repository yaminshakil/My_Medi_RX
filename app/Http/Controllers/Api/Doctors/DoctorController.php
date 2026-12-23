<?php

namespace App\Http\Controllers\Api\Doctors;

use App\Http\Controllers\Controller;
use App\Http\Requests\Doctor\CreateDoctorProfileRequest;
use App\Http\Requests\Doctor\UpdateDoctorProfileRequest;
use App\Http\Resources\Doctors\DoctorResource;
use App\Models\Doctor;
use App\Services\ApiResponseService;
use App\Services\Doctors\DoctorEducationService;
use App\Services\Doctors\DoctorExperienceService;
use App\Services\Doctors\DoctorService;
use App\Services\Profile\ProfileServices;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class DoctorController extends Controller
{
    public function __construct(
        protected ProfileServices $profileService,
        protected DoctorService $doctorService,
        protected DoctorExperienceService $doctorExperienceService,
        protected DoctorEducationService $DoctorEducationService,
    ) {}

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $seesAll = $request->user()->hasAnyRole(['Admin', 'Doctor']);
        $doctors = $seesAll ? $this->doctorService->all() : $this->doctorService->bookable();

        return ApiResponseService::success(
            $doctors->map(fn (Doctor $doctor): DoctorResource => (new DoctorResource($doctor))->withoutContact(! $seesAll)),
            'Doctors retrieved successfully!'
        );
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(CreateDoctorProfileRequest $request)
    {
        $data = $request->validated();

        $doctor = $this->profileService->createDoctorProfile($data);

        $doctorData = new DoctorResource($doctor);

        return ApiResponseService::success($doctorData, 'Profile created successfully!');
    }

    /**
     * Display the specified resource.
     */
    public function show(Request $request, string $id)
    {
        $doctor = $this->profileService->getDoctorProfile($id);
        abort_if($doctor === null, 404, 'Doctor not found.');
        $doctorData = (new DoctorResource($doctor))->withoutContact(! $request->user()->hasAnyRole(['Admin', 'Doctor']));

        return ApiResponseService::success($doctorData, 'Profile retrived successfully!');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateDoctorProfileRequest $request, string $id)
    {
        abort_if($this->profileService->getDoctorProfile($id) === null, 404, 'Doctor not found.');

        $data = $request->validated();

        $this->profileService->updateDoctorProfile($data);
        $doctor = $this->profileService->getDoctorProfile($id);

        $doctorData = new DoctorResource($doctor);

        return ApiResponseService::success($doctorData, 'Profile created successfully!');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        $doctor = $this->profileService->getDoctorProfile($id);
        abort_if($doctor === null, 404, 'Doctor not found.');
        Gate::authorize('delete', $doctor);

        $this->doctorService->delete($doctor);

        return ApiResponseService::success([], 'Doctor Deleted successfully.');
    }
}
