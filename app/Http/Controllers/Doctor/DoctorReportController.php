<?php

namespace App\Http\Controllers\Doctor;

use App\Http\Controllers\Controller;
use App\Models\ClinicalNote;
use App\Services\Doctors\DoctorAnalyticsService;
use App\Services\Doctors\DoctorReportExporter;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A doctor's own statistics and exports.
 */
class DoctorReportController extends Controller
{
    public function index(Request $request, DoctorAnalyticsService $analytics): Response
    {
        return Inertia::render('Doctor/Reports', [
            'report'    => $analytics->dashboard($request->user()),
            'followUps' => ClinicalNote::query()
                ->with('patient:id,name,patient_number')
                ->whereHas('patient')
                ->where('doctor_id', $request->user()->id)
                ->where('is_flagged', true)
                ->orderByRaw('follow_up_on IS NULL')
                ->orderBy('follow_up_on')
                ->limit(20)
                ->get()
                ->map(fn (ClinicalNote $note): array => [
                    'id'           => $note->id,
                    'patient_id'   => $note->patient_id,
                    'patient'      => $note->patient->name,
                    'note'         => str($note->note)->limit(120)->toString(),
                    'follow_up_on' => $note->follow_up_on?->toDateString(),
                ]),
        ]);
    }

    public function export(Request $request, string $format, DoctorReportExporter $exporter): HttpResponse|StreamedResponse
    {
        return $exporter->download($request->user(), $format);
    }
}
