<?php

namespace App\Http\Controllers\Admin\Hospitals;

use App\Http\Controllers\Controller;
use App\Http\Requests\Hospital\HospitalReportRequest;
use App\Models\Hospital;
use App\Services\Hospitals\CurrentHospital;
use App\Services\Hospitals\HospitalReportService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class HospitalReportController extends Controller
{
    public function __construct(private HospitalReportService $reports, private CurrentHospital $currentHospital) {}

    public function index(HospitalReportRequest $request): Response
    {
        $hospital = $this->resolveHospital($request);

        return Inertia::render('Admin/Hospitals/Reports/Index', [
            'report'    => $hospital ? $this->reports->build($hospital, $request->from(), $request->to(), $request->groupBy()) : null,
            'hospitals' => $request->user()->hasRole('Admin')
                ? Hospital::query()->orderBy('hospital_name')->get(['id', 'hospital_name'])
                : [],
            'filters' => [
                'hospital_id' => $hospital?->id,
                'from'        => $request->from()->toDateString(),
                'to'          => $request->to()->toDateString(),
                'group_by'    => $request->groupBy(),
            ],
            'maxRangeDays' => HospitalReportService::MAX_RANGE_DAYS,
        ]);
    }

    public function export(HospitalReportRequest $request, string $format): HttpResponse|StreamedResponse
    {
        abort_unless(in_array($format, ['csv', 'pdf'], true), 404);

        $hospital = $this->resolveHospital($request);
        abort_if($hospital === null, 404);

        $report = $this->reports->build($hospital, $request->from(), $request->to(), $request->groupBy());
        $fileName = sprintf('hospital-%d-report-%s-to-%s', $hospital->id, $report['period']['from'], $report['period']['to']);

        if ($format === 'pdf') {
            // The PDF maker cannot draw Bangla; the browser can, and prints it to PDF.
            if (preg_match('/\p{Bengali}/u', $html = view('reports.hospital-report', ['report' => $report, 'print' => true])->render()) === 1) {
                return response($html);
            }

            return Pdf::loadView('reports.hospital-report', ['report' => $report, 'print' => false])
                ->setPaper('a4', 'landscape')
                ->download($fileName.'.pdf');
        }

        return response()->streamDownload(
            fn () => $this->writeCsv($report),
            $fileName.'.csv',
            ['Content-Type' => 'text/csv; charset=UTF-8'],
        );
    }

    private function resolveHospital(HospitalReportRequest $request): ?Hospital
    {
        return $this->currentHospital->resolve(
            $request->user(),
            $request->filled('hospital_id') ? $request->integer('hospital_id') : null,
        );
    }

    /**
     * @param  array<string, mixed>  $report
     */
    private function writeCsv(array $report): void
    {
        $output = fopen('php://output', 'wb');

        if ($output === false) {
            throw new \RuntimeException('Unable to open the report output stream.');
        }

        // Excel needs this mark to show Bangla correctly.
        fwrite($output, "\xEF\xBB\xBF");
        $write = fn (array $row) => fputcsv($output, array_map(fn ($value) => $this->spreadsheetSafe($value), $row), ',', '"', '');
        $rate = fn (?float $value): string => $value === null ? '' : $value.'%';

        $write(['Hospital report', $report['hospital']['name']]);
        $write(['Period', $report['period']['from'].' to '.$report['period']['to']]);
        $write([]);

        $summary = $report['summary'];
        $write(['Summary', 'Value']);
        $write(['Appointments', $summary['appointments']]);
        $write(['Completed visits', $summary['completed']]);
        $write(['Of these visits, walk-ins without an appointment', $summary['walk_ins']]);
        $write(['Cancelled', $summary['cancelled']]);
        $write(['No-shows', $summary['absent']]);
        $write(['Still pending or confirmed', $summary['upcoming']]);
        $write(['Unique patients seen', $summary['unique_patients']]);
        $write(['New patients', $summary['new_patients']]);
        $write(['Fulfilment rate', $rate($summary['fulfilment_rate'])]);
        $write(['Cancellation rate', $rate($summary['cancellation_rate'])]);
        $write(['No-show rate', $rate($summary['no_show_rate'])]);
        $write([]);

        $write([$report['period']['group_by'] === 'month' ? 'Month' : 'Date', 'Appointments', 'Completed visits', 'Unique patients', 'Cancelled', 'No-shows', 'Fulfilment rate']);
        foreach ($report['trend'] as $row) {
            $write([$row['period'], $row['appointments'], $row['completed'], $row['unique_patients'], $row['cancelled'], $row['absent'], $rate($row['fulfilment_rate'])]);
        }
        $write([]);

        $write(['Doctor', 'Departments', 'Appointments', 'Consultations', 'Unique patients', 'Prescriptions', 'Cancelled', 'No-shows', 'Fulfilment rate']);
        foreach ($report['doctors'] as $row) {
            $write([$row['name'], $row['departments'], $row['appointments'], $row['completed'], $row['unique_patients'], $row['prescriptions'], $row['cancelled'], $row['absent'], $rate($row['fulfilment_rate'])]);
        }
        $write([]);

        $write(['Department', 'Doctors', 'Appointments', 'Completed visits', 'Share of visits', 'Rostered shifts', 'Rostered hours', 'Visits per shift', 'Fulfilment rate']);
        foreach ($report['departments'] as $row) {
            $write([$row['name'], $row['doctors'], $row['appointments'], $row['completed'], $rate($row['share_of_visits']), $row['rostered_shifts'], $row['rostered_hours'], $row['visits_per_shift'], $rate($row['fulfilment_rate'])]);
        }

        $write([]);

        $write(['Blood group', 'Component', 'In stock now', 'Collected', 'Issued', 'Discarded', 'Expired']);
        foreach ($report['blood'] as $row) {
            $write([$row['group'], $row['component'], $row['in_stock'], $row['collected'], $row['issued'], $row['discarded'], $row['expired']]);
        }
        $write([]);

        $write(['Doctor attendance', 'Days', 'Check-ins', 'Hours', 'Not checked out']);
        foreach ($report['attendance'] as $row) {
            $write([$row['name'], $row['days'], $row['visits'], $row['hours'], $row['open']]);
        }

        fclose($output);
    }

    /**
     * Stops a spreadsheet from running a value such as "=HYPERLINK(...)" as a formula.
     */
    private function spreadsheetSafe(mixed $value): mixed
    {
        if (is_string($value) && preg_match('/^[\s\x00-\x1f]*[=+\-@]/u', $value) === 1) {
            return "'".$value;
        }

        return $value;
    }
}
