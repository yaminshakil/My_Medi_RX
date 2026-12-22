<?php

namespace App\Services\Admin;

use App\Models\AuditLog;
use App\Models\Doctor;
use App\Models\Prescription;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The files an administrator can download about the whole platform.
 */
class PlatformReports
{
    /** Report => the extra permission it needs, or null. */
    public const REPORTS = [
        'analytics'     => 'staff.analytics.view',
        'users'         => 'staff.users.view',
        'doctors'       => 'staff.users.view',
        'prescriptions' => 'staff.prescriptions.monitor',
        'audit'         => 'staff.logs.view',
    ];

    /** A PDF with more rows than this is slow to make and to read. */
    public const PDF_ROWS = 500;

    public function __construct(private readonly PlatformAnalytics $analytics) {}

    public function download(string $report, string $format, CarbonImmutable $from, CarbonImmutable $to, string $interval): Response|StreamedResponse
    {
        [$title, $headings, $rows] = $this->build($report, $from, $to, $interval);
        $name = "medirx-{$report}-".($report === 'analytics' ? $interval.'-'.today()->toDateString() : "{$from->toDateString()}-to-{$to->toDateString()}");

        if ($format === 'pdf') {
            $shown = collect($rows)->take(self::PDF_ROWS + 1);

            $view = [
                'title'    => $title,
                'period'   => $report === 'analytics' ? ucfirst($interval) : "{$from->format('d M Y')} – {$to->format('d M Y')}",
                'headings' => $headings,
                'rows'     => $shown->take(self::PDF_ROWS),
                'isCut'    => $shown->count() > self::PDF_ROWS,
            ];

            // The PDF maker cannot draw Bangla; the browser can, and prints it to PDF.
            if (preg_match('/\p{Bengali}/u', (string) json_encode($view['rows'], JSON_UNESCAPED_UNICODE)) === 1) {
                return response()->view('reports.platform-report', [...$view, 'print' => true]);
            }

            return Pdf::loadView('reports.platform-report', [...$view, 'print' => false])->setPaper('a4', 'landscape')->download($name.'.pdf');
        }

        return response()->streamDownload(function () use ($headings, $rows): void {
            $output = fopen('php://output', 'wb');
            // Excel needs this mark to show Bangla correctly.
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, $headings, ',', '"', '');

            foreach ($rows as $row) {
                fputcsv($output, array_map($this->safe(...), $row), ',', '"', '');
            }

            fclose($output);
        }, $name.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return array{0: string, 1: list<string>, 2: iterable<int, list<mixed>>}
     */
    private function build(string $report, CarbonImmutable $from, CarbonImmutable $to, string $interval): array
    {
        $between = [$from->startOfDay(), $to->endOfDay()];

        return match ($report) {
            'users' => ['User accounts', ['ID', 'Name', 'Email', 'Mobile', 'Role', 'Status', 'Email confirmed', 'Joined'],
                User::query()->with('roles')->whereBetween('created_at', $between)->lazyById(500)->map(fn (User $user): array => [
                    $user->id, $user->name, $user->email, $user->mobile, $user->roles->pluck('name')->unique()->implode(', '), $user->currentStatus(), $user->email_verified_at ? 'Yes' : 'No', $user->created_at?->toDateString(),
                ])],
            'doctors' => ['Doctors', ['ID', 'Name', 'Email', 'BMDC number', 'Specialization', 'Qualification', 'Approval', 'Prescriptions', 'Joined'],
                Doctor::query()->whereHas('user')->with('user:id,name,email')->whereBetween('created_at', $between)
                    ->addSelect(['prescriptions_total' => Prescription::query()->selectRaw('COUNT(*)')->whereColumn('prescriptions.doctor_id', 'doctors.user_id')])
                    ->lazyById(500)->map(fn (Doctor $doctor): array => [
                        $doctor->id, $doctor->user->name, $doctor->user->email, $doctor->registration_no, $doctor->specialization, $doctor->qualification, $doctor->verification_status, $doctor->prescriptions_total, $doctor->created_at?->toDateString(),
                    ])],
            // No diagnosis or medicines: this is an operations report, not a medical record.
            'prescriptions' => ['Prescriptions', ['Number', 'Date', 'Doctor', 'Patient number', 'Medicines', 'Status', 'QR scans', 'Open flags'],
                Prescription::query()->with(['doctor:id,name', 'patient' => fn ($query) => $query->withTrashed()->select('id', 'patient_number')])
                    ->withCount(['medications', 'scans', 'flags as open_flags_count' => fn ($query) => $query->where('status', 'open')])
                    ->whereBetween('created_at', $between)->lazyById(500)->map(fn (Prescription $prescription): array => [
                        $prescription->prescription_number, $prescription->created_at?->toDateTimeString(), $prescription->doctor?->name, $prescription->patient?->patient_number, $prescription->medications_count, $prescription->status, $prescription->scans_count, $prescription->open_flags_count,
                    ])],
            'audit' => ['System log', ['Time', 'Kind', 'Level', 'Action', 'Description', 'Person', 'IP address'],
                AuditLog::query()->whereBetween('created_at', $between)->lazyById(500)->map(fn (AuditLog $log): array => [
                    $log->created_at?->toDateTimeString(), $log->category, $log->level, $log->action, $log->description, $log->user_name, $log->ip_address,
                ])],
            default => $this->analyticsRows($interval),
        };
    }

    /**
     * @return array{0: string, 1: list<string>, 2: list<list<mixed>>}
     */
    private function analyticsRows(string $interval): array
    {
        $report = $this->analytics->report($interval);
        $adherence = collect($report['adherence']['series'])->pluck('rate', 'date');
        $prescriptions = collect($report['prescriptions']['series'])->keyBy('date');
        $rows = collect($report['growth']['series'])->map(fn (array $row): array => [
            'From '.$row['date'], $row['patients'], $row['doctors'], $prescriptions[$row['date']]['prescriptions'], $prescriptions[$row['date']]['scans'], $adherence[$row['date']] ?? '-',
        ]);

        $rows->push([
            'Total for this time', $report['growth']['series']->sum('patients'), $report['growth']['series']->sum('doctors'),
            $report['prescriptions']['inPeriod'], $report['prescriptions']['scans'], $report['adherence']['rate'] ?? '-',
        ]);
        $rows->push(['Completed medicine courses (%)', '', '', '', '', $report['adherence']['completionRate'] ?? '-']);

        foreach ($report['regions'] as $region) {
            $rows->push(['Region: '.($region['region'] ?? 'Not recorded'), '', '', $region['total'], '', '']);
        }

        return ['Platform analytics', ['Period', 'New patients', 'New doctors', 'Prescriptions', 'QR scans', 'Doses taken (%)'], $rows->all()];
    }

    /** A cell that starts like a formula would run in a spreadsheet. */
    private function safe(mixed $value): mixed
    {
        return is_string($value) && preg_match('/^[\s\x00-\x1f]*[=+\-@]./u', $value) === 1 ? "'".$value : $value;
    }
}
