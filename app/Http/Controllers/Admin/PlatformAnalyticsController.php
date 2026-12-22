<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\PlatformAnalytics;
use App\Services\Admin\Staff;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PlatformAnalyticsController extends Controller
{
    public function __invoke(Request $request, PlatformAnalytics $analytics): Response
    {
        $interval = array_key_exists((string) $request->query('interval'), PlatformAnalytics::INTERVALS) ? $request->query('interval') : 'daily';

        return Inertia::render('Admin/Analytics', [
            'report'    => $analytics->report($interval),
            'canExport' => Staff::can($request->user(), 'staff.reports.export'),
        ]);
    }
}
