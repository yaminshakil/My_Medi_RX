<?php

namespace App\Http\Controllers\Api\Medicines;

use App\Http\Controllers\Controller;
use App\Http\Requests\Eprescription\CreateManufacturerRequest;
use App\Http\Requests\Eprescription\UpdateManufacturerRequest;
use App\Models\Manufacturer;
use App\Models\Setting;
use App\Services\ApiResponseService;
use App\Services\Eprescriptions\ManufacturerService;
use Illuminate\Http\Request;

class ManufacturerController extends Controller
{
    protected ManufacturerService $service;

    public function __construct(ManufacturerService $service)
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

        $manufacturers = $this->service->getAll($perPage, $search);

        return response()->json($manufacturers);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(CreateManufacturerRequest $request)
    {
        $validated = $request->validated();

        $menufacturer = $this->service->create($validated);

        return ApiResponseService::success($menufacturer, 'Manufacturer created successfully!');
    }

    /**
     * Display the specified resource.
     */
    public function show(Manufacturer $manufacturer)
    {
        return ApiResponseService::success($manufacturer, 'Manufacturer retrieved successfully.');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateManufacturerRequest $request, string $id)
    {
        $validated = $request->validated();

        $manufacturer = $this->service->update($id, $validated);

        $manufacturer = $this->service->find($id);

        return ApiResponseService::success($manufacturer, 'Manufacturer updated successfully!');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        $manufacturer = $this->service->find($id);
        if ($manufacturer) {
            $this->service->delete($id);

            return ApiResponseService::success([], 'Manufacturer deleted successfully!');
        }

        return ApiResponseService::success([], 'No Manufacturer found');
    }
}
