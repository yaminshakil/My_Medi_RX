<?php

namespace App\Services\Doctors;

use App\Models\PrescriptionMedicine;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Turns a doctor's statistics and prescription log into a CSV or PDF file.
 */
class DoctorReportExporter
{
    public function __construct(private readonly DoctorAnalyticsService $analytics) {}

    public function download(User $user, string $format, ?CarbonImmutable $from = null, ?CarbonImmutable $to = null): Response|StreamedResponse
    {
        $dashboard = $this->analytics->dashboard($user);
        $period = $from || $to
            ? $this->analytics->prescriptionSummary($user, $from?->startOfDay() ?? CarbonImmutable::create(2000), $to?->endOfDay() ?? CarbonImmutable::now())
            : null;
        $periodName = trim(($from?->format('d M Y') ?? '').' – '.($to?->format('d M Y') ?? now()->format('d M Y')));

        if ($format === 'csv') {
            $prescriptions = $this->analytics->prescriptionLogsQuery($user, $from, $to)
                ->with([
                    'patient:id,name,patient_number',
                    'medications.medicine:id,brand_name,generic_name,strength',
                ])
                ->lazy(500);

            return response()->streamDownload(function () use ($dashboard, $prescriptions, $period, $periodName): void {
                $output = fopen('php://output', 'wb');

                if ($output === false) {
                    throw new \RuntimeException('Unable to open the report output stream.');
                }

                // Excel needs this mark to show Bangla correctly.
                fwrite($output, "\xEF\xBB\xBF");
                fputcsv($output, ['Section', 'Date', 'Patient', 'Patient number', 'Prescription number', 'Diagnosis', 'Medicines', 'Visit type', 'Status'], ',', '"', '');
                fputcsv($output, ['Daily analytics', today()->toDateString(), 'Patients', $dashboard['daily']['patients']], ',', '"', '');
                fputcsv($output, ['Daily analytics', today()->toDateString(), 'Prescriptions issued', $dashboard['daily']['prescriptions']], ',', '"', '');
                fputcsv($output, ['Daily analytics', today()->toDateString(), 'New visits', $dashboard['daily']['new_visits']], ',', '"', '');
                fputcsv($output, ['Daily analytics', today()->toDateString(), 'Follow-up visits', $dashboard['daily']['follow_up_visits']], ',', '"', '');
                fputcsv($output, ['Monthly analytics', now()->format('Y-m'), 'Patients', $dashboard['monthly']['patients']], ',', '"', '');
                fputcsv($output, ['Monthly analytics', now()->format('Y-m'), 'Prescriptions issued', $dashboard['monthly']['prescriptions']], ',', '"', '');
                fputcsv($output, ['Monthly analytics', now()->format('Y-m'), 'New visits', $dashboard['monthly']['new_visits']], ',', '"', '');
                fputcsv($output, ['Monthly analytics', now()->format('Y-m'), 'Follow-up visits', $dashboard['monthly']['follow_up_visits']], ',', '"', '');
                if ($period !== null) {
                    fputcsv($output, ['Chosen dates', $periodName, 'Patients', $period['patients']], ',', '"', '');
                    fputcsv($output, ['Chosen dates', $periodName, 'Prescriptions issued', $period['prescriptions']], ',', '"', '');
                    fputcsv($output, ['Chosen dates', $periodName, 'New visits', $period['new_visits']], ',', '"', '');
                    fputcsv($output, ['Chosen dates', $periodName, 'Follow-up visits', $period['follow_up_visits']], ',', '"', '');
                }

                fputcsv($output, ['30-day adherence', '', 'Eligible doses', $dashboard['adherence']['eligible_doses']], ',', '"', '');
                fputcsv($output, ['30-day adherence', '', 'Taken', $dashboard['adherence']['taken']], ',', '"', '');
                fputcsv($output, ['30-day adherence', '', 'Missed', $dashboard['adherence']['missed']], ',', '"', '');
                fputcsv($output, ['30-day adherence', '', 'Skipped', $dashboard['adherence']['skipped']], ',', '"', '');
                fputcsv($output, ['30-day adherence', '', 'Compliance percentage', $dashboard['adherence']['percentage'] ?? 'Not available'], ',', '"', '');

                foreach ($prescriptions as $prescription) {
                    $medications = $prescription->medications
                        ->map(static function (PrescriptionMedicine $medication): string {
                            $name = $medication->medicine?->brand_name
                                ?? $medication->medicine?->generic_name
                                ?? 'Medicine';

                            return trim($name.' '.$medication->strength.' '.$medication->dosage);
                        })
                        ->implode('; ');

                    fputcsv($output, [
                        'Prescription log',
                        $prescription->created_at?->toDateTimeString(),
                        $this->spreadsheetSafe($prescription->patient?->name),
                        $this->spreadsheetSafe($prescription->patient?->patient_number),
                        $this->spreadsheetSafe($prescription->prescription_number),
                        $this->spreadsheetSafe($prescription->diagnosis),
                        $this->spreadsheetSafe($medications),
                        $prescription->is_followup ? 'Follow-up' : 'New',
                        $prescription->status,
                    ], ',', '"', '');
                }

                fclose($output);
            }, 'doctor-'.$user->id.'-clinical-report.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        $prescriptions = $this->analytics->prescriptionLogsQuery($user, $from, $to)
            ->with([
                'patient:id,name,patient_number',
                'medications.medicine:id,brand_name,generic_name,strength',
            ])
            ->limit(100)
            ->get();

        $view = [
            'doctor'        => $user,
            'profile'       => $user->doctor,
            'dashboard'     => $dashboard,
            'prescriptions' => $prescriptions,
            'period'        => $period,
            'periodName'    => $periodName,
        ];

        // The PDF maker cannot draw Bangla; the browser can, and prints it to PDF.
        if (preg_match('/\p{Bengali}/u', $html = view('reports.doctor-analytics', [...$view, 'print' => true])->render()) === 1) {
            return response($html);
        }

        return Pdf::loadView('reports.doctor-analytics', [...$view, 'print' => false])->download('doctor-'.$user->id.'-clinical-report.pdf');
    }

    private function spreadsheetSafe(?string $value): ?string
    {
        if ($value !== null && preg_match('/^[\s\x00-\x1f]*[=+\-@]/u', $value) === 1) {
            return "'".$value;
        }

        return $value;
    }
}
