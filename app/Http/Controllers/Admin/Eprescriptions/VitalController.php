<?php

namespace App\Http\Controllers\Admin\Eprescriptions;

use App\Http\Controllers\Controller;
use App\Http\Requests\Eprescription\VitalCreateRequest;
use App\Interfaces\Eprescriptions\VitalRepositoryInterface;

class VitalController extends Controller
{
    protected $vitalRepository;

    public function __construct(VitalRepositoryInterface $vitalRepository)
    {
        $this->vitalRepository = $vitalRepository;
    }

    public function store(VitalCreateRequest $request)
    {
        $data = $request->validated();
        $this->vitalRepository->create($data);

        return redirect()->back()->with('success', 'Vital created successfully.');
    }
}
