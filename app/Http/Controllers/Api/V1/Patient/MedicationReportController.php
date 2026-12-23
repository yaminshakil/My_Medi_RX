<?php

namespace App\Http\Controllers\Api\V1\Patient;

use App\Http\Controllers\Controller;
use App\Models\MedicationLog;
use App\Models\Patient;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class MedicationReportController extends Controller
{
    private function patient(Request $request): Patient
    {
        return Patient::where('user_id', $request->user()->id)
            ->firstOrFail();
    }

    private function getLogs(Request $request, Patient $patient)
    {
        $filters = $request->validate([
            'from' => ['nullable', 'date'],
            'to'   => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        return $patient->medicationLogs()
            ->with('medication')
            ->when(
                $filters['from'] ?? null,
                fn ($q, $date) => $q->whereDate('scheduled_at', '>=', $date)
            )
            ->when(
                $filters['to'] ?? null,
                fn ($q, $date) => $q->whereDate('scheduled_at', '<=', $date)
            )
            ->orderBy('scheduled_at')
            ->get();
    }

    public function index(Request $request)
    {
        $patient = $this->patient($request);
        $logs = $this->getLogs($request, $patient);

        return response()->json([
            'patient' => [
                'name'           => $patient->name,
                'patient_number' => $patient->patient_number,
            ],
            'total_doses' => $logs->count(),
            'taken'       => $logs->where('status', 'taken')->count(),
            'missed'      => $logs->where('status', 'missed')->count(),
            'skipped'     => $logs->where('status', 'skipped')->count(),
            'logs'        => $logs,
        ]);
    }

    /**
     * Prescriptions, medicines, dose history and vaccinations in one report.
     * As a page to print it also shows Bangla text, which the PDF font cannot.
     */
    public function pdf(Request $request): Response|View
    {
        $patient = $this->patient($request);
        // A history holds what has happened, not the doses still to come.
        $logs = $this->getLogs($request, $patient)
            ->reject(fn (MedicationLog $log): bool => $log->status === 'upcoming' && $log->scheduled_at->isFuture());
        $filters = $request->validate(['format' => ['nullable', 'in:pdf,print']]);
        $from = $request->date('from');
        $to = $request->date('to');
        $printable = ($filters['format'] ?? 'pdf') === 'print';

        $data = [
            'patient'       => $patient,
            'logs'          => $logs,
            'from'          => $from,
            'to'            => $to,
            'printable'     => $printable,
            'medicines'     => $patient->medications()->with('schedules')->orderBy('medicine_name')->get(),
            'prescriptions' => $patient->prescriptions()
                ->where('status', 'issued')
                ->with(['doctor', 'medications.medicine'])
                ->when($from, fn ($query) => $query->whereDate('created_at', '>=', $from))
                ->when($to, fn ($query) => $query->whereDate('created_at', '<=', $to))
                ->get(),
            'vaccinations' => $patient->vaccinationRecords()
                ->whereNotNull('administered_at')
                ->with(['vaccine', 'child'])
                ->orderBy('administered_at')
                ->get(),
        ];

        // The PDF maker cannot draw Bangla, so the website shows the page to print instead.
        if (! $printable && ! $request->is('api/*')
            && preg_match('/\p{Bengali}/u', view('reports.medication-history', $data)->render()) === 1) {
            $printable = $data['printable'] = true;
        }

        return $printable
            ? view('reports.medication-history', $data)
            : Pdf::loadView('reports.medication-history', $data)->download('health-report-'.now()->format('Y-m-d').'.pdf');
    }
}
