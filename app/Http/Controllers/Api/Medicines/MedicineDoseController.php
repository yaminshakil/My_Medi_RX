<?php

namespace App\Http\Controllers\Api\Medicines;

use App\Http\Controllers\Controller;
use App\Http\Requests\Eprescription\CreateMedicineDosesRequest;
use App\Http\Requests\Eprescription\UpdateMedicineDosesRequest;
use App\Http\Resources\Medicines\MedicineDoseResource;
use App\Models\MedicineDose;
use App\Models\Setting;
use App\Services\ApiResponseService;
use App\Services\Eprescriptions\MedicineDoseService;
use Illuminate\Http\Request;

class MedicineDoseController extends Controller
{
    protected MedicineDoseService $service;

    public function __construct(MedicineDoseService $service)
    {
        $this->service = $service;
    }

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

        $doses = $this->service->getAll($perPage, $search);
        $dosesdata = [
            'doses'   => MedicineDoseResource::collection($doses),
            'filters' => $request->only(['search', 'per_page']),
        ];

        return ApiResponseService::success($dosesdata, 'Medicine doses retrieved successfully.', page: $doses);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(CreateMedicineDosesRequest $request)
    {
        $data = $request->validated();

        $data['created_by'] = auth()->id();
        $doses = $this->service->create($data);
        $doses = new MedicineDoseResource($doses);

        return ApiResponseService::success($doses, 'Medicine dose created successfully.');
    }

    /**
     * Display the specified resource.
     */
    public function show(MedicineDose $medicines_dose)
    {
        return ApiResponseService::success(new MedicineDoseResource($medicines_dose), 'Medicine dose retrieved successfully.');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateMedicineDosesRequest $request, string $id)
    {
        abort_if($this->service->getById($id) === null, 404, 'Medicine dose not found.');

        $data = $request->validated();

        $data['updated_by'] = auth()->id();
        $this->service->update($id, $data);
        $doses = $this->service->getById($id);
        $doses = new MedicineDoseResource($doses);

        return ApiResponseService::success($doses, 'Medicine dose created successfully.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        $this->service->delete($id);

        return ApiResponseService::success([], 'Medicine dose deleted successfully.');
    }
}
