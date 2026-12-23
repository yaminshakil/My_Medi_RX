<?php

namespace App\Http\Controllers\Api\Hospitals;

use App\Http\Controllers\Controller;
use App\Http\Requests\Hospital\HospitalStoreRequest;
use App\Http\Resources\HospitalResource;
use App\Interfaces\HospitalRepositoryInterface;
use App\Models\Hospital;
use App\Models\Setting;
use App\Services\ApiResponseService;
use App\Services\Hospitals\CurrentHospital;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class HospitalController extends Controller
{
    public function __construct(
        private readonly HospitalRepositoryInterface $hospitalRepository,
        private readonly CurrentHospital $currentHospital,
    ) {}

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $recordsPerPage = Setting::getValue('records_per_page', 10);
        $search = null;
        if ($request->filled('search')) {
            $search = $request->search;
        }
        $perPage = $request->input('per_page', $recordsPerPage); // default 10
        $hospitals = $this->hospitalRepository->getAllHospital($perPage, $search, withApproved: ! $request->user()->hasRole('Hospital'));

        return ApiResponseService::success($hospitals, 'Hospitals retrieved successfully!', page: $hospitals->resource);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(HospitalStoreRequest $request)
    {
        abort_if($request->user()->hospital !== null, 409, 'Your account already has a hospital.');

        $hospital = $this->hospitalRepository->createHospital($request->validated());

        return ApiResponseService::success($hospital, 'Hospital created successfully!');
    }

    /**
     * Display the specified resource.
     */
    public function show(Request $request, string $id)
    {
        $hospital = $this->findHospital($id);
        abort_unless($hospital->isOpenTo($request->user()), 404);
        $hospital = $this->hospitalRepository->getHospitalById($hospital->uuid);

        return ApiResponseService::success($hospital, 'Hospital retrieved successfully!');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(HospitalStoreRequest $request, string $id)
    {
        $hospital = $this->findHospital($id);
        $this->currentHospital->authorizeFor($request->user(), $hospital->id);
        $this->hospitalRepository->updateHospital($request->validated(), $hospital->id);

        return ApiResponseService::success(new HospitalResource($hospital->fresh()), 'Hospital updated successfully!');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        $this->hospitalRepository->deleteHospital($this->findHospital($id)->id);

        return ApiResponseService::success(null, 'Hospital deleted successfully!');
    }

    /** The app may send the public uuid or the numeric id. */
    private function findHospital(string $id): Hospital
    {
        return Hospital::query()->where(Str::isUuid($id) ? 'uuid' : 'id', $id)->firstOrFail();
    }

    /**
     * Display a listing of the resource.
     */
    public function getAllHospitalType(Request $request)
    {
        $hospitalTypes = $this->hospitalRepository->getAllHospitalType();

        return ApiResponseService::success($hospitalTypes, 'Hospital types retrieved successfully!');
    }
}
