<?php

namespace App\Http\Controllers\Admin\Hospitals;

use App\Http\Controllers\Controller;
use App\Http\Requests\Hospital\DischargeSummaryRequest;
use App\Models\DischargeSummary;
use App\Models\Hospital;
use App\Models\Patient;
use App\Services\Hospitals\CurrentHospital;
use App\Services\Hospitals\PatientRecordService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class DischargeSummaryController extends Controller
{
    public function __construct(private CurrentHospital $currentHospital, private PatientRecordService $records) {}

    public function create(Request $request, Patient $patient): Response
    {
        $hospital = $this->openRecord($request, $patient);

        return $this->form($request, $hospital, $patient, null);
    }

    public function store(DischargeSummaryRequest $request, Patient $patient): RedirectResponse
    {
        $hospital = $this->openRecord($request, $patient);
        $data = $this->checkedData($request, $hospital);

        $summary = $this->records->saveSummary($hospital, $patient, $request->user(), $data, $request->boolean('finalize'));

        return $this->afterSave($request, $hospital, $patient, $summary);
    }

    public function edit(Request $request, DischargeSummary $summary): Response|RedirectResponse
    {
        $hospital = $this->summaryHospital($request, $summary);

        if ($summary->isFinalized()) {
            return redirect()->route('hospital.records.summaries.pdf', [$summary, ...$this->adminQuery($request, $hospital)]);
        }

        return $this->form($request, $hospital, $summary->patient, $summary);
    }

    public function update(DischargeSummaryRequest $request, DischargeSummary $summary): RedirectResponse
    {
        $hospital = $this->summaryHospital($request, $summary);
        $data = $this->checkedData($request, $hospital);

        $summary = $this->records->saveSummary($hospital, $summary->patient, $request->user(), $data, $request->boolean('finalize'), $summary);

        return $this->afterSave($request, $hospital, $summary->patient, $summary);
    }

    public function destroy(Request $request, DischargeSummary $summary): RedirectResponse
    {
        $hospital = $this->summaryHospital($request, $summary);

        if ($summary->isFinalized()) {
            throw ValidationException::withMessages(['summary' => 'A finalized discharge summary cannot be deleted.']);
        }

        $summary->delete();

        return redirect()
            ->route('hospital.records.show', [$summary->patient, ...$this->adminQuery($request, $hospital)])
            ->with('success', 'Draft discharge summary deleted.');
    }

    public function pdf(Request $request, DischargeSummary $summary): \Symfony\Component\HttpFoundation\Response
    {
        $this->summaryHospital($request, $summary);

        $summary->load(['hospital', 'patient', 'doctor', 'department', 'finalizer']);

        return Pdf::loadView('reports.discharge-summary', ['summary' => $summary])
            ->setPaper('a4')
            ->stream("discharge-summary-{$summary->patient->patient_number}-{$summary->discharge_date->toDateString()}.pdf");
    }

    private function form(Request $request, Hospital $hospital, Patient $patient, ?DischargeSummary $summary): Response
    {
        return Inertia::render('Admin/Hospitals/PatientRecords/DischargeForm', [
            'hospital'      => $hospital->only(['id', 'hospital_name']),
            'hospitalQuery' => array_filter([
                ...$this->adminQuery($request, $hospital),
                'lookup' => $request->input('lookup'),
            ]),
            'patient'     => $this->records->presentPatient($patient),
            'summary'     => $summary ? $this->records->presentSummary($summary) : null,
            'doctors'     => $this->records->doctorOptions($hospital),
            'departments' => $this->records->departmentOptions($hospital),
            'conditions'  => collect(DischargeSummary::CONDITIONS)
                ->map(fn (string $label, string $value): array => ['value' => $value, 'label' => $label])
                ->values(),
        ]);
    }

    /**
     * The validated fields, after checking the doctor and department work at this hospital.
     *
     * @return array<string, mixed>
     */
    private function checkedData(DischargeSummaryRequest $request, Hospital $hospital): array
    {
        $data = $request->summaryData();

        if (! empty($data['doctor_id']) && ! in_array((int) $data['doctor_id'], array_column($this->records->doctorOptions($hospital), 'id'), true)) {
            throw ValidationException::withMessages(['doctor_id' => 'Choose a doctor who works at this hospital.']);
        }

        if (! empty($data['department_id']) && ! in_array((int) $data['department_id'], array_column($this->records->departmentOptions($hospital), 'id'), true)) {
            throw ValidationException::withMessages(['department_id' => 'Choose a department of this hospital.']);
        }

        return $data;
    }

    private function afterSave(Request $request, Hospital $hospital, Patient $patient, DischargeSummary $summary): RedirectResponse
    {
        $message = $summary->isFinalized() ? 'Discharge summary finalized.' : 'Draft discharge summary saved.';

        return redirect()
            ->route('hospital.records.show', [$patient, ...$this->adminQuery($request, $hospital)])
            ->with('success', $message);
    }

    private function openRecord(Request $request, Patient $patient): Hospital
    {
        $hospital = $this->currentHospital->resolve(
            $request->user(),
            $request->filled('hospital_id') ? $request->integer('hospital_id') : null,
        );
        abort_if($hospital === null, 404);
        abort_unless($this->records->canOpen($hospital, $patient, $request->input('lookup')), 404);

        return $hospital;
    }

    /**
     * The hospital a summary belongs to, after checking the user may act for it.
     */
    private function summaryHospital(Request $request, DischargeSummary $summary): Hospital
    {
        $this->currentHospital->authorizeFor($request->user(), $summary->hospital_id);

        return $summary->hospital;
    }

    /**
     * @return array<string, int>
     */
    private function adminQuery(Request $request, Hospital $hospital): array
    {
        return $request->user()->hasRole('Admin') ? ['hospital_id' => $hospital->id] : [];
    }
}
