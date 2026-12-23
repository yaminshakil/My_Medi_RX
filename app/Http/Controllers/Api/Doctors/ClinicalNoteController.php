<?php

namespace App\Http\Controllers\Api\Doctors;

use App\Http\Controllers\Controller;
use App\Http\Requests\Doctor\ClinicalNoteRequest;
use App\Models\ClinicalNote;
use App\Models\Patient;
use App\Services\ApiResponseService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** A doctor's private notes about a patient. Only the doctor who wrote a note sees it. */
class ClinicalNoteController extends Controller
{
    public function index(Request $request, int $patient): JsonResponse
    {
        return ApiResponseService::success(ClinicalNote::query()
            ->where('doctor_id', $request->user()->id)
            ->where('patient_id', Patient::query()->findOrFail($patient)->id)
            ->latest('id')
            ->limit(100)
            ->get()
            ->map($this->present(...)));
    }

    public function store(ClinicalNoteRequest $request, int $patient): JsonResponse
    {
        $note = ClinicalNote::query()->create([
            ...$request->details(),
            'patient_id' => Patient::query()->findOrFail($patient)->id,
            'doctor_id'  => $request->user()->id,
        ]);

        return ApiResponseService::success($this->present($note), 'Note saved.', Response::HTTP_CREATED);
    }

    public function update(ClinicalNoteRequest $request, int $note): JsonResponse
    {
        $note = $this->own($request, $note);
        $note->update($request->details());

        return ApiResponseService::success($this->present($note), 'Note saved.');
    }

    public function destroy(Request $request, int $note): JsonResponse
    {
        $this->own($request, $note)->delete();

        return ApiResponseService::success([], 'Note deleted.');
    }

    private function own(Request $request, int $note): ClinicalNote
    {
        return ClinicalNote::query()->where('doctor_id', $request->user()->id)->findOrFail($note);
    }

    /**
     * @return array{id: int, patient_id: int, note: string, is_flagged: bool, follow_up_on: string|null, created_at: string|null}
     */
    private function present(ClinicalNote $note): array
    {
        return [
            'id'           => $note->id,
            'patient_id'   => (int) $note->patient_id,
            'note'         => $note->note,
            'is_flagged'   => (bool) $note->is_flagged,
            'follow_up_on' => $note->follow_up_on?->toDateString(),
            'created_at'   => $note->created_at?->toIso8601String(),
        ];
    }
}
