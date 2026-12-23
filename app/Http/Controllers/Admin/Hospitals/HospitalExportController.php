<?php

namespace App\Http\Controllers\Admin\Hospitals;

use App\Http\Controllers\Controller;
use App\Services\Hospitals\CurrentHospital;
use App\Services\Hospitals\HospitalListExporter;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Downloads one of the hospital's working lists for the chosen dates. */
class HospitalExportController extends Controller
{
    public function __invoke(Request $request, string $list, string $format, CurrentHospital $currentHospital, HospitalListExporter $exporter): Response
    {
        $data = $request->validate([
            'hospital_id' => ['nullable', 'integer'],
            'from'        => ['nullable', 'date_format:Y-m-d'],
            'to'          => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        // The blood bank pages show an administrator every hospital at once; so does their file.
        $isEveryHospital = str_starts_with($list, 'blood-') && ! $request->filled('hospital_id') && $request->user()->hasRole('Admin');
        $hospital = $isEveryHospital ? null : $currentHospital->fromRequest($request);
        abort_if($hospital === null && ! $isEveryHospital, 404);

        $from = CarbonImmutable::parse($data['from'] ?? $data['to'] ?? 'today')->startOfDay();
        $to = CarbonImmutable::parse($data['to'] ?? $from)->max($from)->endOfDay();

        return $exporter->download($hospital, $list, $format, $from, $to);
    }
}
