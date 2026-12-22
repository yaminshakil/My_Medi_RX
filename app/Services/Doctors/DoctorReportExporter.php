<?php

namespace App\Services\Doctors;

use App\Models\PrescriptionMedicine;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Turns a doctor's statistics and prescription log into a CSV or PDF file.
 */
class DoctorReportExporter
{
    public function __construct(private readonly DoctorAnalyticsService $analytics) {}

    public function download(User $user, string $format): Response|StreamedResponse
    {
        $dashboard = $this->analytics->dashboard($user);

        if ($format === 'csv') {
            $prescriptions = $this->analytics->prescriptionLogsQuery($user)
                ->with([
                    'patient:id,name,patient_number',
                    'medications.medicine:id,brand_name,generic_name,strength',
                ])
                ->lazy(500);

            return response()->streamDownload(function () use ($dashboard, $prescriptions): void {
                $output = fopen('php://output', 'wb');

                if ($output === false) {
                    throw new \RuntimeException('Unable to open the report output stream.');
                }

                fputcsv($output, ['Section', 'Date', 'Patient', 'Patient number', 'Prescription number', 'Diagnosis', 'Medicines', 'Visit type', 'Status'], ',', '"', '');
                fputcsv($output, ['Daily analytics', today()->toDateString(), 'Patients', $dashboard['daily']['patients']], ',', '"', '');
                fputcsv($output, ['Daily analytics', today()->toDateString(), 'Prescriptions issued', $dashboard['daily']['prescriptions']], ',', '"', '');
                fputcsv($output, ['Daily analytics', today()->toDateString(), 'New visits', $dashboard['daily']['new_visits']], ',', '"', '');
                fputcsv($output, ['Daily analytics', today()->toDateString(), 'Follow-up visits', $dashboard['daily']['follow_up_visits']], ',', '"', '');
                fputcsv($output, ['Monthly analytics', now()->format('Y-m'), 'Patients', $dashboard['monthly']['patients']], ',', '"', '');
                fputcsv($output, ['Monthly analytics', now()->format('Y-m'), 'Prescriptions issued', $dashboard['monthly']['prescriptions']], ',', '"', '');
                fputcsv($output, ['Monthly analytics', now()->format('Y-m'), 'New visits', $dashboard['monthly']['new_visits']], ',', '"', '');
                fputcsv($output, ['Monthly analytics', now()->format('Y-m'), 'Follow-up visits', $dashboard['monthly']['follow_up_visits']], ',', '"', '');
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

        $prescriptions = $this->analytics->prescriptionLogsQuery($user)
            ->with([
                'patient:id,name,patient_number',
                'medications.medicine:id,brand_name,generic_name,strength',
            ])
            ->limit(100)
            ->get();

        $pdf = Pdf::loadView('reports.doctor-analytics', [
            'doctor'        => $user,
            'profile'       => $user->doctor,
            'dashboard'     => $dashboard,
            'prescriptions' => $prescriptions,
        ]);

        return $pdf->download('doctor-'.$user->id.'-clinical-report.pdf');
    }

    private function spreadsheetSafe(?string $value): ?string
    {
        if ($value !== null && preg_match('/^[\s\x00-\x1f]*[=+\-@]/u', $value) === 1) {
            return "'".$value;
        }

        return $value;
    }
}
