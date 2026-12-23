<?php

namespace App\Http\Controllers\Doctor;

use App\Http\Controllers\Controller;
use App\Models\Patient;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * One patient's record on paper: a page the browser prints or saves as PDF, so Bangla stays readable.
 */
class ClinicalSummaryController extends Controller
{
    public function __invoke(Request $request, Patient $patient): View
    {
        $patient->load([
            'vitals'         => fn ($query) => $query->limit(1),
            'medicalHistory' => fn ($query) => $query->latest('id'),
            'documents'      => fn ($query) => $query->latest('id')->limit(30),
            'appointments'   => fn ($query) => $query->with('doctor:id,name')->latest('appointment_date')->limit(20),
            'prescriptions'  => fn ($query) => $query->where('status', '!=', 'draft')
                ->with(['doctor:id,name', 'medications.medicine:id,brand_name,generic_name'])->limit(20),
        ]);

        return view('reports.clinical-summary', [
            'patient' => $patient,
            'doses'   => $patient->medicationLogs()->where('scheduled_at', '>=', today()->subDays(29))->where('scheduled_at', '<=', now())
                ->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status'),
            'viewer'   => $request->user(),
            'isBangla' => app()->getLocale() === 'bn',
        ]);
    }
}
