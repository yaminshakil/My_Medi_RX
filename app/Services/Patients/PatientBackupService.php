<?php

namespace App\Services\Patients;

use App\Models\MedicationLog;
use App\Models\Patient;
use App\Models\PatientBackup;
use App\Models\PatientDocument;
use App\Models\PatientMedication;
use App\Models\Prescription;
use App\Models\PrescriptionMedicine;
use App\Models\VaccinationSchedule;
use App\Models\Vaccine;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * Encrypted copies of a patient's profile, medicines, dose history, vaccinations
 * and a list of their prescriptions and documents.
 */
class PatientBackupService
{
    private const KEEP = 5;

    private const PROFILE = [
        'name', 'date_of_birth', 'age', 'gender', 'phone', 'email', 'address', 'city', 'blood_group', 'marital_status',
        'emergency_contact_name', 'emergency_contact_phone', 'emergency_contact_relationship',
    ];

    private const NOT_RESTORED = ['id', 'created_at', 'updated_at', 'deleted_at'];

    public function __construct(private readonly MedicationLogGenerator $doses) {}

    /**
     * An automatic backup is skipped when there is nothing new to save.
     */
    public function create(Patient $patient, bool $automatic = false, ?PatientBackup $keep = null): ?PatientBackup
    {
        $data = $this->snapshot($patient);
        $summary = array_map('count', $data);
        $json = json_encode($data, JSON_THROW_ON_ERROR);
        $latest = $patient->backups()->latest('id')->first();

        if ($automatic && (array_sum(Arr::except($summary, 'profile')) === 0 || ($latest && Crypt::decryptString($latest->payload) === $json))) {
            return null;
        }

        $backup = $patient->backups()->create([
            'is_automatic' => $automatic,
            'payload'      => Crypt::encryptString($json),
            'summary'      => $summary,
        ]);

        $newest = $patient->backups()->latest('id')->limit(self::KEEP)->pluck('id');
        $patient->backups()->whereNotIn('id', $newest->push($keep?->id)->filter())->delete();

        return $backup;
    }

    /**
     * Medicines go back to how they were in the backup. Dose history and
     * vaccinations are only added where they are missing, so nothing recorded
     * after the backup is lost. The profile only gets back what is empty now.
     * Prescriptions and documents belong to the doctor or hospital: the copy is
     * there to download, not to put back.
     *
     * @return array<string, int> How many of each kind were put back
     */
    public function restore(PatientBackup $backup): array
    {
        $data = $this->contents($backup);
        $patient = $backup->patient;

        return DB::transaction(function () use ($data, $patient): array {
            [$medicineIds, $medicines] = $this->restoreMedicines($patient, $data['medicines']);
            $scheduleIds = $this->restoreSchedules($data['schedules'], $medicineIds);
            $doses = $this->restoreDoses($patient, $data['doses'], $medicineIds, $scheduleIds);
            [$childIds, $children] = $this->restoreChildren($patient, $data['children']);
            $vaccinations = $this->restoreVaccinations($patient, $data['vaccinations'], $childIds);

            $profile = $this->restoreProfile($patient, $data['profile'][0] ?? []);

            foreach ($patient->medications()->whereKey($medicineIds)->with('schedules')->get() as $medicine) {
                $medicine->schedules->each(fn ($schedule) => $this->doses->refresh($schedule));
            }

            return compact('medicines', 'doses', 'children', 'vaccinations', 'profile');
        });
    }

    /**
     * @return array<string, list<array<string, mixed>>>
     */
    private function snapshot(Patient $patient): array
    {
        $medicines = $patient->medications()->with('schedules')->orderBy('id')->get();

        return [
            'profile'   => [Arr::only($patient->fresh()->getAttributes(), self::PROFILE)],
            'medicines' => $this->rows($medicines),
            'schedules' => $this->rows($medicines->pluck('schedules')->flatten()),
            // Doses still to come are created again from the schedules.
            'doses' => MedicationLog::query()
                ->where('patient_id', $patient->id)
                ->whereIn('status', ['taken', 'missed', 'skipped'])
                ->orderBy('id')
                ->toBase()
                ->get()
                ->map(fn (object $row): array => (array) $row)
                ->all(),
            'children'      => $this->rows($patient->children()->orderBy('id')->get()),
            'vaccinations'  => $this->rows($patient->vaccinationRecords()->orderBy('id')->get()),
            'prescriptions' => $patient->prescriptions()->where('status', 'issued')->with(['doctor', 'medications.medicine'])->get()
                ->map(fn (Prescription $prescription): array => [
                    'number'    => $prescription->prescription_number,
                    'date'      => $prescription->created_at?->toDateString(),
                    'doctor'    => $prescription->doctor?->name,
                    'diagnosis' => $prescription->diagnosis,
                    'medicines' => $prescription->medications->map(fn (PrescriptionMedicine $item): array => [
                        'name' => $item->medicine?->brand_name,
                        ...$item->only(['strength', 'dosage', 'duration', 'advice']),
                    ])->all(),
                ])->all(),
            'documents' => $patient->documents()->with('hospital:id,hospital_name')->orderBy('id')->get()
                ->map(fn (PatientDocument $document): array => [
                    'title'    => $document->title,
                    'category' => $document->category?->value,
                    'date'     => $document->document_date?->toDateString(),
                    'hospital' => $document->hospital?->hospital_name,
                    'file'     => $document->original_name,
                ])->all(),
        ];
    }

    /**
     * @return array<string, list<array<string, mixed>>>
     */
    public function contents(PatientBackup $backup): array
    {
        return json_decode(Crypt::decryptString($backup->payload), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * @param  array<string, mixed>  $saved
     */
    private function restoreProfile(Patient $patient, array $saved): int
    {
        $current = $patient->getAttributes();
        $missing = array_filter($saved, fn (mixed $value, string $field): bool => filled($value) && blank($current[$field] ?? null), ARRAY_FILTER_USE_BOTH);

        return $missing === [] ? 0 : $this->fill($patient, $missing);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array{0: array<int, int>, 1: int}
     */
    private function restoreMedicines(Patient $patient, array $rows): array
    {
        $ids = [];
        $changed = 0;

        foreach ($rows as $row) {
            $medicine = $patient->medications()->withTrashed()->find($row['id']);
            // The pill count is kept: pills taken since the backup are gone.
            $ignored = $medicine ? [...self::NOT_RESTORED, 'remaining_quantity', 'total_quantity'] : self::NOT_RESTORED;
            $medicine ??= new PatientMedication;
            $changed += $this->fill($medicine, [
                ...Arr::except($row, $ignored),
                'patient_id'               => $patient->id,
                'prescription_medicine_id' => PrescriptionMedicine::query()->whereKey($row['prescription_medicine_id'])->value('id'),
                'deleted_at'               => null,
            ]);
            $ids[$row['id']] = $medicine->id;
        }

        return [$ids, $changed];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array<int, int>  $medicineIds
     * @return array<int, int>
     */
    private function restoreSchedules(array $rows, array $medicineIds): array
    {
        $medicines = PatientMedication::query()->whereKey($medicineIds)->get()->keyBy('id');
        $ids = [];

        foreach ($rows as $row) {
            $medicine = $medicines->get($medicineIds[$row['patient_medication_id']] ?? null);

            if ($medicine) {
                $schedule = $medicine->schedules()->find($row['id']) ?? $medicine->schedules()->make();
                $this->fill($schedule, [...Arr::except($row, self::NOT_RESTORED), 'patient_medication_id' => $medicine->id]);
                $ids[$row['id']] = $schedule->id;
            }
        }

        return $ids;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array<int, int>  $medicineIds
     * @param  array<int, int>  $scheduleIds
     */
    private function restoreDoses(Patient $patient, array $rows, array $medicineIds, array $scheduleIds): int
    {
        $added = 0;

        foreach (array_chunk($rows, 500) as $chunk) {
            $doses = [];

            foreach ($chunk as $row) {
                if (isset($scheduleIds[$row['medication_schedule_id']], $medicineIds[$row['patient_medication_id']])) {
                    $doses[] = [
                        ...Arr::except($row, ['id']),
                        'patient_id'             => $patient->id,
                        'medication_schedule_id' => $scheduleIds[$row['medication_schedule_id']],
                        'patient_medication_id'  => $medicineIds[$row['patient_medication_id']],
                    ];
                }
            }

            $added += MedicationLog::query()->insertOrIgnore($doses);
        }

        return $added;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array{0: array<int, int>, 1: int}
     */
    private function restoreChildren(Patient $patient, array $rows): array
    {
        $ids = [];
        $added = 0;

        foreach ($rows as $row) {
            $child = $patient->children()->find($row['id']);

            if (! $child) {
                $child = $patient->children()->create(Arr::except($row, self::NOT_RESTORED));
                $added++;
            }

            $ids[$row['id']] = $child->id;
        }

        return [$ids, $added];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array<int, int>  $childIds
     */
    private function restoreVaccinations(Patient $patient, array $rows, array $childIds): int
    {
        $vaccines = Vaccine::query()->pluck('id')->flip();
        $schedules = VaccinationSchedule::query()->pluck('id')->flip();
        $added = 0;

        foreach ($rows as $row) {
            $childId = $row['patient_child_id'] === null ? null : $childIds[$row['patient_child_id']];
            $exists = $patient->vaccinationRecords()
                ->where('patient_child_id', $childId)
                ->where('vaccine_id', $row['vaccine_id'])
                ->where('dose_number', $row['dose_number'])
                ->exists();

            if ($exists || ! $vaccines->has($row['vaccine_id'])) {
                continue;
            }

            $patient->vaccinationRecords()->create([
                ...Arr::except($row, [...self::NOT_RESTORED, 'uuid', 'reminded_at']),
                'patient_child_id'        => $childId,
                'vaccination_schedule_id' => $schedules->has($row['vaccination_schedule_id']) ? $row['vaccination_schedule_id'] : null,
            ]);
            $added++;
        }

        return $added;
    }

    /**
     * @param  Collection<int, Model>  $models
     * @return list<array<string, mixed>>
     */
    private function rows(Collection $models): array
    {
        return $models->map(fn (Model $model): array => $model->getAttributes())->values()->all();
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function fill(Model $model, array $values): int
    {
        $model->setRawAttributes([...$model->getAttributes(), ...$values]);
        $changed = ! $model->exists || $model->isDirty();
        $model->save();

        return (int) $changed;
    }
}
