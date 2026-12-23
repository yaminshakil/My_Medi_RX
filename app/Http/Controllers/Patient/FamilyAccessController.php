<?php

namespace App\Http\Controllers\Patient;

use App\Http\Controllers\Controller;
use App\Services\Patients\FamilyAccessService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Lets a patient share a read-only view of their medicines with family or a caregiver.
 */
class FamilyAccessController extends Controller
{
    public function __construct(private readonly FamilyAccessService $family) {}

    public function index(Request $request): Response
    {
        return Inertia::render('Patient/Family/Index', $this->family->overview($request->user()));
    }

    public function store(Request $request): RedirectResponse
    {
        $this->family->invite($request->user(), $request->only(['email', 'relationship']));

        return back();
    }

    public function accept(Request $request, int $caregiver): RedirectResponse
    {
        $this->family->accept($request->user(), $caregiver);

        return back();
    }

    public function destroy(Request $request, int $caregiver): RedirectResponse
    {
        $this->family->end($request->user(), $caregiver);

        return redirect()->route('patient.care.family');
    }

    public function show(Request $request, int $caregiver): Response
    {
        return Inertia::render('Patient/Family/Show', $this->family->shared($request->user(), $caregiver));
    }
}
