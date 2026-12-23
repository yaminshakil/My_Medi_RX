<?php

namespace App\Http\Controllers\Doctor;

use App\Http\Controllers\Controller;
use App\Http\Requests\Doctor\ClinicalNoteRequest;
use App\Models\ClinicalNote;
use App\Models\Patient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * A doctor's private notes. Every query is limited to the doctor who wrote them.
 */
class ClinicalNoteController extends Controller
{
    public function store(ClinicalNoteRequest $request, int $patient): RedirectResponse
    {
        ClinicalNote::query()->create([
            ...$request->details(),
            'patient_id' => Patient::query()->findOrFail($patient)->id,
            'doctor_id'  => $request->user()->id,
        ]);

        return back();
    }

    public function update(ClinicalNoteRequest $request, int $note): RedirectResponse
    {
        $this->own($request, $note)->update($request->details());

        return back();
    }

    public function destroy(Request $request, int $note): RedirectResponse
    {
        $this->own($request, $note)->delete();

        return back();
    }

    private function own(Request $request, int $note): ClinicalNote
    {
        return ClinicalNote::query()->where('doctor_id', $request->user()->id)->findOrFail($note);
    }
}
