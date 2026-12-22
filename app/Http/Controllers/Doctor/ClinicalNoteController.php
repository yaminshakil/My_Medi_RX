<?php

namespace App\Http\Controllers\Doctor;

use App\Http\Controllers\Controller;
use App\Models\ClinicalNote;
use App\Models\Patient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * A doctor's private notes. Every query is limited to the doctor who wrote them.
 */
class ClinicalNoteController extends Controller
{
    public function store(Request $request, int $patient): RedirectResponse
    {
        ClinicalNote::query()->create([
            ...$this->validated($request),
            'patient_id' => Patient::query()->findOrFail($patient)->id,
            'doctor_id'  => $request->user()->id,
        ]);

        return back();
    }

    public function update(Request $request, int $note): RedirectResponse
    {
        $this->own($request, $note)->update($this->validated($request));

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

    /**
     * @return array{note: string, is_flagged: bool, follow_up_on: string|null}
     */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'note'         => ['required', 'string', 'max:5000'],
            'is_flagged'   => ['nullable', 'boolean'],
            'follow_up_on' => ['nullable', 'date_format:Y-m-d'],
        ]);

        return [
            'note'         => $data['note'],
            'is_flagged'   => (bool) ($data['is_flagged'] ?? false),
            'follow_up_on' => $data['follow_up_on'] ?? null,
        ];
    }
}
