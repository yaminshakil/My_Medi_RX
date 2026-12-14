<?php

namespace App\Http\Controllers\Admin\Hospitals;

use App\Http\Controllers\Controller;
use App\Http\Requests\Hospital\MedicalHistoryRequest;
use App\Models\Hospital;
use App\Models\Patient;
use App\Models\PatientMedicalHistory;
use App\Services\Hospitals\CurrentHospital;
use App\Services\Hospitals\MedicalHistoryService;
use App\Services\Hospitals\PatientRecordService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PatientMedicalHistoryController extends Controller
{
    public function __construct(
        private CurrentHospital $currentHospital,
        private PatientRecordService $records,
        private MedicalHistoryService $history,
    ) {}

    public function store(MedicalHistoryRequest $request, Patient $patient): RedirectResponse
    {
        $hospital = $this->hospitalFor($request, $patient);

        $entry = $this->history->save($hospital, $patient, $request->user(), $request->validated());

        return back()->with('success', "\"{$entry->title}\" added to the medical history.");
    }

    public function update(MedicalHistoryRequest $request, PatientMedicalHistory $entry): RedirectResponse
    {
        $hospital = $this->ownerHospital($request, $entry);

        $this->history->save($hospital, $entry->patient, $request->user(), $request->validated(), $entry);

        return back()->with('success', "\"{$entry->title}\" updated.");
    }

    /**
     * Removes an entry. It is soft-deleted, so a mistaken click loses nothing.
     */
    public function destroy(Request $request, PatientMedicalHistory $entry): RedirectResponse
    {
        $this->ownerHospital($request, $entry);

        $entry->delete();

        return back()->with('success', "\"{$entry->title}\" removed from the medical history.");
    }

    private function hospitalFor(Request $request, Patient $patient): Hospital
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
     * Only the hospital that recorded an entry may change it.
     */
    private function ownerHospital(Request $request, PatientMedicalHistory $entry): Hospital
    {
        abort_if($entry->hospital_id === null, 404);
        $this->currentHospital->authorizeFor($request->user(), $entry->hospital_id);

        return $entry->hospital;
    }
}
