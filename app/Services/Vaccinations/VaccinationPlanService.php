<?php

namespace App\Services\Vaccinations;

use App\Models\Patient;
use App\Models\PatientChild;
use App\Models\VaccinationRecord;
use App\Models\VaccinationSchedule;
use App\Models\Vaccine;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Turns the national timetable into dated vaccinations for one person, and
 * moves later doses when an earlier one is given late.
 */
class VaccinationPlanService
{
    /** The polio birth dose is only given in the first 14 days. */
    private const OLDEST_AGE_IN_DAYS = ['OPV0' => 14];

    private const YEARLY = ['FLU'];

    /**
     * Doses the person already has, whatever their status, are left alone.
     */
    public function plan(Patient $patient, ?PatientChild $child = null): int
    {
        [$bornOn, $gender] = $child
            ? [$child->date_of_birth, $child->gender]
            : [$patient->date_of_birth, $patient->gender];

        if (! $bornOn) {
            throw ValidationException::withMessages(['date_of_birth' => 'Add the date of birth to your profile first.']);
        }

        $bornOn = CarbonImmutable::parse($bornOn);
        $audiences = $this->audiencesFor($bornOn, $gender);

        return $this->create($patient, $child, $bornOn, $this->schedules($audiences));
    }

    /**
     * One adult vaccine on its own; the first dose is on the day they choose.
     */
    public function planOptional(Patient $patient, Vaccine $vaccine, string $startDate): int
    {
        $schedules = $this->schedules(['adult'])->where('vaccine_id', $vaccine->id);

        if ($schedules->isEmpty()) {
            throw ValidationException::withMessages(['vaccine_id' => 'This vaccine is not an optional adult vaccine.']);
        }

        return $this->create($patient, null, null, $schedules, CarbonImmutable::parse($startDate));
    }

    public function complete(VaccinationRecord $record, string $givenOn): void
    {
        DB::transaction(function () use ($record, $givenOn): void {
            $record->update(['status' => 'completed', 'administered_at' => $givenOn]);
            $this->moveLaterDoses($record);
        });
    }

    /**
     * @return list<string>
     */
    private function audiencesFor(CarbonImmutable $bornOn, ?string $gender): array
    {
        $age = (int) $bornOn->diffInYears(today());
        $isFemale = strtolower((string) $gender) === 'female';

        return array_keys(array_filter([
            'child' => $age < 5,
            'girl'  => $isFemale && $age < 15,
            'woman' => $isFemale && $age >= 15 && $age < 50,
            'adult' => $age >= 18,
        ]));
    }

    /**
     * @param  list<string>  $audiences
     * @return Collection<int, VaccinationSchedule>
     */
    private function schedules(array $audiences): Collection
    {
        return VaccinationSchedule::query()
            ->whereIn('audience', $audiences)
            ->where('is_active', true)
            ->whereHas('vaccine', fn (Builder $query) => $query->where('is_active', true))
            ->with('vaccine')
            ->orderBy('vaccine_id')
            ->orderBy('dose_number')
            ->get();
    }

    /**
     * @param  Collection<int, VaccinationSchedule>  $schedules
     */
    private function create(Patient $patient, ?PatientChild $child, ?CarbonImmutable $bornOn, Collection $schedules, ?CarbonImmutable $startOn = null): int
    {
        return DB::transaction(function () use ($patient, $child, $bornOn, $schedules, $startOn): int {
            // One plan at a time for each patient, so a double click adds nothing twice.
            Patient::query()->whereKey($patient->id)->lockForUpdate()->first();
            $added = 0;

            foreach ($schedules->groupBy('vaccine_id') as $doses) {
                $oldestAge = self::OLDEST_AGE_IN_DAYS[$doses->first()->vaccine->code] ?? null;

                if ($oldestAge !== null && $bornOn?->diffInDays(today()) > $oldestAge) {
                    continue;
                }

                $existing = $this->records($patient->id, $child?->id, (int) $doses->first()->vaccine_id)->get()->keyBy('dose_number');
                $previous = null;

                foreach ($doses as $dose) {
                    if ($record = $existing->get($dose->dose_number)) {
                        $previous = CarbonImmutable::parse($record->administered_at ?? $record->scheduled_date ?? today());

                        continue;
                    }

                    $due = $this->dueDate($dose, $bornOn, $previous, $startOn);
                    $patient->vaccinationRecords()->create([
                        'patient_child_id'        => $child?->id,
                        'vaccine_id'              => $dose->vaccine_id,
                        'vaccination_schedule_id' => $dose->id,
                        'dose_number'             => $dose->dose_number,
                        'scheduled_date'          => $due->toDateString(),
                        'status'                  => 'scheduled',
                    ]);
                    $previous = $due;
                    $added++;
                }
            }

            return $added;
        });
    }

    private function dueDate(VaccinationSchedule $dose, ?CarbonImmutable $bornOn, ?CarbonImmutable $previous, ?CarbonImmutable $startOn): CarbonImmutable
    {
        $due = $bornOn && $dose->recommended_age_days !== null
            ? $bornOn->addDays($dose->recommended_age_days)
            : ($startOn ?? CarbonImmutable::today());

        if ($previous && $dose->interval_days) {
            $due = $due->max($previous->addDays($dose->interval_days));
        }

        // A late childhood dose keeps its real date, so it shows as overdue.
        return $dose->audience === 'child' ? $due : $due->max(CarbonImmutable::today());
    }

    private function moveLaterDoses(VaccinationRecord $record): void
    {
        $previous = CarbonImmutable::parse($record->administered_at);
        $later = $this->records($record->patient_id, $record->patient_child_id, (int) $record->vaccine_id)
            ->where('dose_number', '>', $record->dose_number)
            ->with('schedule')
            ->orderBy('dose_number')
            ->get();

        foreach ($later as $next) {
            if ($next->status === 'completed') {
                $previous = CarbonImmutable::parse($next->administered_at ?? $next->scheduled_date);

                continue;
            }

            if ($next->status !== 'scheduled' || ! $next->schedule?->interval_days || ! $next->scheduled_date) {
                continue;
            }

            $earliest = $previous->addDays($next->schedule->interval_days);

            if ($next->scheduled_date->lt($earliest)) {
                $next->forceFill(['scheduled_date' => $earliest->toDateString(), 'reminded_at' => null])->save();
            }

            $previous = CarbonImmutable::parse($next->scheduled_date);
        }

        if ($later->isEmpty() && in_array($record->vaccine?->code, self::YEARLY, true)) {
            $record->patient->vaccinationRecords()->create([
                'patient_child_id'        => $record->patient_child_id,
                'vaccine_id'              => $record->vaccine_id,
                'vaccination_schedule_id' => $record->vaccination_schedule_id,
                'dose_number'             => $record->dose_number + 1,
                'scheduled_date'          => $previous->addYear()->toDateString(),
                'status'                  => 'scheduled',
            ]);
        }
    }

    /**
     * @return Builder<VaccinationRecord>
     */
    private function records(int $patientId, ?int $childId, int $vaccineId): Builder
    {
        return VaccinationRecord::query()
            ->where('patient_id', $patientId)
            ->where('patient_child_id', $childId)
            ->where('vaccine_id', $vaccineId);
    }
}
