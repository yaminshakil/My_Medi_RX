<?php

namespace App\Http\Controllers\Doctor;

use App\Http\Controllers\Controller;
use App\Services\Doctors\DoctorAnalyticsService;
use App\Services\Doctors\DoctorReportExporter;
use Carbon\CarbonImmutable;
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
            'followUps' => $analytics->followUps($request->user()),
        ]);
    }

    public function export(Request $request, string $format, DoctorReportExporter $exporter): HttpResponse|StreamedResponse
    {
        $dates = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to'   => ['nullable', 'date_format:Y-m-d', ...($request->filled('from') ? ['after_or_equal:from'] : [])],
        ]);

        return $exporter->download(
            $request->user(),
            $format,
            isset($dates['from']) ? CarbonImmutable::parse($dates['from']) : null,
            isset($dates['to']) ? CarbonImmutable::parse($dates['to']) : null,
        );
    }
}
