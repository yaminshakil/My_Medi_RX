<?php

namespace App\Http\Controllers\Admin\Hospitals;

use App\Http\Controllers\Controller;
use App\Http\Requests\Hospital\HospitalStoreRequest;
use App\Interfaces\HospitalRepositoryInterface;
use App\Models\Hospital;
use App\Models\HospitalType;
use App\Models\Setting;
use App\Services\Hospitals\CurrentHospital;
use Illuminate\Http\Request;
use Inertia\Inertia;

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
        $hospital = $this->hospitalRepository->getAllHospital($perPage, $search, isActive: $request->filled('status') ? $request->boolean('status') : null);

        return Inertia::render('Admin/Hospitals/Main', [
            'hospital' => $hospital,
            'filters'  => $request->only(['search', 'per_page', 'status']),
            'status'   => session('status'),
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(Request $request)
    {
        // One account looks after one hospital.
        if ($own = $this->ownHospital($request)) {
            return to_route('hospital.verification', $own->uuid);
        }

        $hospitalTypes = HospitalType::where('status', true)
            ->orderBy('sort_order')
            ->get(['id', 'name']);

        return Inertia::render('Admin/Hospitals/Create', [
            'hospitalTypes' => $hospitalTypes,
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(HospitalStoreRequest $request)
    {
        if ($own = $this->ownHospital($request)) {
            return to_route('hospital.verification', $own->uuid)->with('error', 'Your account already has a hospital.');
        }

        $hospital = $this->hospitalRepository->createHospital($request->validated());

        return to_route('hospital.verification', $hospital->uuid)
            ->with('success', 'Hospital registered. Now upload its licence and approval documents.');
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Request $request, string $uuid)
    {
        $this->authorizeHospital($request, Hospital::query()->where('uuid', $uuid)->firstOrFail());

        $hospital = $this->hospitalRepository->getHospitalById($uuid);
        $hospitalTypes = HospitalType::where('status', true)
            ->orderBy('sort_order')
            ->get(['id', 'name']);

        return Inertia::render('Admin/Hospitals/Edit', [
            'hospital'      => $hospital,
            'hospitalTypes' => $hospitalTypes,
            'status'        => session('status'),
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(HospitalStoreRequest $request, string $id)
    {
        $this->authorizeHospital($request, Hospital::query()->findOrFail($id));
        $this->hospitalRepository->updateHospital($request->validated(), $id);

        return to_route('hospital.index')->with('success', 'Hospital details saved.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, string $id)
    {
        $this->authorizeHospital($request, Hospital::query()->findOrFail($id));
        $this->hospitalRepository->deleteHospital($id);

        return redirect()->back()->with('success', 'Hospital deleted.');
    }

    private function ownHospital(Request $request): ?Hospital
    {
        return $request->user()->hasRole('Admin') ? null : $request->user()->hospital;
    }

    private function authorizeHospital(Request $request, Hospital $hospital): void
    {
        $this->currentHospital->authorizeFor($request->user(), $hospital->id);
    }
}
