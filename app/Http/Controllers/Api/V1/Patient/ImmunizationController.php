<?php

namespace App\Http\Controllers\Api\V1\Patient;

use App\Http\Controllers\Controller;
use App\Models\Patient;
use App\Models\PatientChild;
use App\Models\VaccinationRecord;
use App\Models\Vaccine;
use App\Services\Vaccinations\VaccinationPlanService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * Vaccination plans for a patient and their children.
 */
class ImmunizationController extends Controller
{
    public function __construct(private readonly VaccinationPlanService $plans) {}

    public function index(Request $request): JsonResponse
    {
        $patient = $this->patient($request);
        $records = $patient->vaccinationRecords()
            ->with('vaccine:id,name,code,description')
            ->orderBy('scheduled_date')
            ->orderBy('id')
            ->get()
            ->groupBy(fn (VaccinationRecord $record): string => (string) $record->patient_child_id);

        $people = $patient->children()->orderByDesc('date_of_birth')->get()
            ->map(fn (PatientChild $child): array => $this->person($child->id, $child->name, $child->date_of_birth?->toDateString(), $child->gender, $records->get((string) $child->id)))
            ->prepend($this->person(null, $patient->name, $patient->date_of_birth?->toDateString(), $patient->gender, $records->get('')));

        return response()->json([
            'data' => [
                'people'   => $people->values(),
                'optional' => Vaccine::query()
                    ->where('is_active', true)
                    ->whereHas('schedules', fn (Builder $query) => $query->where('audience', 'adult')->where('is_active', true))
                    ->whereDoesntHave('records', fn (Builder $query) => $query->where('patient_id', $patient->id)->whereNull('patient_child_id'))
                    ->orderBy('name')
                    ->get(['id', 'name', 'code', 'description']),
            ],
        ]);
    }

    public function storeChild(Request $request): JsonResponse
    {
        $patient = $this->patient($request);
        $data = $request->validate([
            'name'          => ['required', 'string', 'max:255'],
            'date_of_birth' => ['required', 'date', 'before_or_equal:today', 'after:-18 years'],
            'gender'        => ['required', Rule::in(['male', 'female', 'other'])],
        ], [
            'date_of_birth.after' => 'Only children under 18 can be added.',
        ]);

        abort_if($patient->children()->count() >= 20, 422, 'You can add up to 20 children.');

        $child = $patient->children()->create($data);
        $this->plans->plan($patient, $child);

        return response()->json(['message' => 'Child added with their vaccination plan.', 'data' => $child], 201);
    }

    public function destroyChild(Request $request, int $child): JsonResponse
    {
        $child = $this->patient($request)->children()->findOrFail($child);
        $child->vaccinationRecords()->delete();
        $child->delete();

        return response()->json(['message' => 'Child removed.']);
    }

    public function plan(Request $request): JsonResponse
    {
        $patient = $this->patient($request);
        $data = $request->validate(['child_id' => ['nullable', 'integer']]);
        $child = isset($data['child_id']) ? $patient->children()->findOrFail($data['child_id']) : null;
        $added = $this->plans->plan($patient, $child);

        return response()->json([
            'message' => $added > 0 ? 'Vaccination plan ready.' : 'No new vaccinations are due for this age.',
            'data'    => ['added' => $added],
        ]);
    }

    public function planOptional(Request $request): JsonResponse
    {
        $data = $request->validate([
            'vaccine_id' => ['required', 'integer', Rule::exists('vaccines', 'id')->withoutTrashed()->where('is_active', true)],
            'start_date' => ['required', 'date', 'after_or_equal:today'],
        ]);
        $added = $this->plans->planOptional($this->patient($request), Vaccine::findOrFail($data['vaccine_id']), $data['start_date']);

        return response()->json(['message' => 'Vaccination added.', 'data' => ['added' => $added]]);
    }

    public function complete(Request $request, int $record): JsonResponse
    {
        $record = $this->patient($request)->vaccinationRecords()->findOrFail($record);
        $data = $request->validate(['given_on' => ['required', 'date', 'before_or_equal:today']]);
        $this->plans->complete($record, $data['given_on']);

        return response()->json(['message' => 'Vaccination recorded.', 'data' => $record->fresh('vaccine')]);
    }

    /**
     * Corrects a dose ticked by mistake, or brings back one that was put aside.
     */
    public function reopen(Request $request, int $record): JsonResponse
    {
        $record = $this->patient($request)->vaccinationRecords()->findOrFail($record);
        $record->update(['status' => 'scheduled', 'administered_at' => null]);

        return response()->json(['message' => 'Vaccination is due again.', 'data' => $record->fresh('vaccine')]);
    }

    public function dismiss(Request $request, int $record): JsonResponse
    {
        $record = $this->patient($request)->vaccinationRecords()->where('status', '!=', 'completed')->findOrFail($record);
        $record->update(['status' => 'cancelled']);

        return response()->json(['message' => 'You will not be reminded about this dose.']);
    }

    private function patient(Request $request): Patient
    {
        return Patient::query()->where('user_id', $request->user()->id)->firstOrFail();
    }

    /**
     * @param  Collection<int, VaccinationRecord>|null  $records
     * @return array<string, mixed>
     */
    private function person(?int $childId, string $name, ?string $bornOn, ?string $gender, ?Collection $records): array
    {
        return [
            'child_id'      => $childId,
            'name'          => $name,
            'date_of_birth' => $bornOn,
            'gender'        => $gender,
            'records'       => ($records ?? collect())->map(fn (VaccinationRecord $record): array => [
                'id'             => $record->id,
                'vaccine'        => $record->vaccine?->name,
                'code'           => $record->vaccine?->code,
                'description'    => $record->vaccine?->description,
                'dose_number'    => $record->dose_number,
                'scheduled_date' => $record->scheduled_date?->toDateString(),
                'given_on'       => $record->administered_at?->toDateString(),
                'status'         => $record->status === 'scheduled' && $record->scheduled_date?->lt(today()) ? 'overdue' : $record->status,
            ])->values(),
        ];
    }
}
