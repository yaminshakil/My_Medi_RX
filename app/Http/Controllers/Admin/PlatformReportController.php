<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\AuditTrail;
use App\Services\Admin\PlatformAnalytics;
use App\Services\Admin\PlatformReports;
use App\Services\Admin\Staff;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PlatformReportController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('Admin/PlatformReports', [
            'reports'   => collect(PlatformReports::REPORTS)->filter(fn (string $permission): bool => Staff::can($request->user(), $permission))->keys(),
            'intervals' => array_keys(PlatformAnalytics::INTERVALS),
            'pdfRows'   => PlatformReports::PDF_ROWS,
        ]);
    }

    public function download(Request $request, string $report, string $format, PlatformReports $reports): HttpResponse|StreamedResponse
    {
        abort_unless(array_key_exists($report, PlatformReports::REPORTS), 404);
        // Downloading must not show more than the page the numbers come from.
        abort_unless(Staff::can($request->user(), PlatformReports::REPORTS[$report]), 403);

        $data = $request->validate([
            'from'     => ['nullable', 'date'],
            'to'       => ['nullable', 'date', Rule::when($request->filled('from'), 'after_or_equal:from')],
            'interval' => ['nullable', Rule::in(array_keys(PlatformAnalytics::INTERVALS))],
        ]);

        AuditTrail::describe("Downloaded the {$report} report (".strtoupper($format).')');

        return $reports->download(
            $report,
            $format,
            CarbonImmutable::parse($data['from'] ?? today()->subDays(29)),
            CarbonImmutable::parse($data['to'] ?? today()),
            $data['interval'] ?? 'daily',
        );
    }
}
