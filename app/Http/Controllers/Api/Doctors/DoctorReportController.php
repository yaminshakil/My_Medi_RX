<?php

namespace App\Http\Controllers\Api\Doctors;

use App\Http\Controllers\Controller;
use App\Models\Prescription;
use App\Services\ApiResponseService;
use App\Services\Doctors\DoctorAnalyticsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The doctor's own numbers: today, this month, adherence of their patients and follow-ups. */
class DoctorReportController extends Controller
{
    public function __invoke(Request $request, DoctorAnalyticsService $analytics): JsonResponse
    {
        $report = $analytics->dashboard($request->user());

        return ApiResponseService::success([
            ...$report,
            'recent_prescriptions' => $report['recent_prescriptions']->map(fn (Prescription $prescription): array => [
                'uuid'       => $prescription->uuid,
                'number'     => $prescription->prescription_number,
                'patient_id' => (int) $prescription->patient_id,
                'patient'    => $prescription->patient?->name,
                'diagnosis'  => $prescription->diagnosis,
                'status'     => $prescription->status,
                'issued_at'  => $prescription->created_at?->toIso8601String(),
            ])->values(),
            'follow_ups' => $analytics->followUps($request->user()),
        ]);
    }
}
