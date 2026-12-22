<?php

namespace App\Http\Controllers\Admin\Patients;

use App\Http\Controllers\Controller;
use App\Models\Patient;
use App\Services\Patients\AdherenceSummaryService;
use App\Services\Patients\MedicationDayDetailsService;
use App\Services\Patients\MedicationHeatmapService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * A patient's medicine calendar for clinic staff, in the same shape the patient's own page uses.
 */
class PatientAdherenceController extends Controller
{
    public function summary(int $patient, AdherenceSummaryService $adherence): JsonResponse
    {
        return response()->json($adherence->summary(Patient::query()->findOrFail($patient)));
    }

    public function streaks(int $patient, AdherenceSummaryService $adherence): JsonResponse
    {
        return response()->json($adherence->streaks(Patient::query()->findOrFail($patient)));
    }

    public function month(Request $request, int $patient, MedicationHeatmapService $heatmap): JsonResponse
    {
        $data = $request->validate([
            'month' => ['required', 'integer', 'between:1,12'],
            'year'  => ['required', 'integer', 'between:2000,2100'],
        ]);

        return response()->json([
            'data' => $heatmap->getMonthlyHeatmap(Patient::query()->findOrFail($patient), (int) $data['month'], (int) $data['year']),
        ]);
    }

    public function day(Request $request, int $patient, MedicationDayDetailsService $details): JsonResponse
    {
        $data = $request->validate(['date' => ['required', 'date_format:Y-m-d']]);

        return response()->json(['data' => $details->getDayDetails(Patient::query()->findOrFail($patient)->id, $data['date'])]);
    }
}
