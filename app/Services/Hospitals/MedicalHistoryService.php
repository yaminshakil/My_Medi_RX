<?php

namespace App\Services\Hospitals;

use App\Enums\MedicalHistoryCategory;
use App\Models\Hospital;
use App\Models\Patient;
use App\Models\PatientMedicalHistory;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * A patient's long-term history as hospital staff see and keep it. The history
 * follows the patient across hospitals; each entry can only be changed by the
 * hospital that recorded it.
 */
class MedicalHistoryService
{
    /**
     * The patient's history, grouped in category order. Allergies are also
     * returned on their own so the page can warn about them up front.
     *
     * @return array{sections: list<array<string, mixed>>, allergies: list<array<string, mixed>>, total: int}
     */
    public function forRecord(Hospital $hospital, Patient $patient): array
    {
        $entries = PatientMedicalHistory::query()
            ->where('patient_id', $patient->id)
            ->with(['hospital:id,hospital_name', 'recorder:id,name,first_name,last_name'])
            ->orderByRaw("case status when 'active' then 0 when 'controlled' then 1 else 2 end")
            ->orderBy('title')
            ->get()
            ->map(fn (PatientMedicalHistory $entry): array => $this->present($hospital, $entry));

        $sections = collect(MedicalHistoryCategory::cases())
            ->map(fn (MedicalHistoryCategory $category): array => [
                'category' => $category->value,
                'label'    => $category->label(),
                'entries'  => $entries->where('category', $category->value)->values()->all(),
            ])
            ->all();

        return [
            'sections'  => $sections,
            'allergies' => $entries
                ->where('category', MedicalHistoryCategory::Allergy->value)
                ->where('status', '!=', 'resolved')
                ->values()
                ->all(),
            'total' => $entries->count(),
        ];
    }

    /**
     * Adds an entry, or updates one when it is given.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException when the same item is already on the history
     */
    public function save(Hospital $hospital, Patient $patient, User $user, array $data, ?PatientMedicalHistory $entry = null): PatientMedicalHistory
    {
        $title = trim((string) $data['title']);

        $duplicate = PatientMedicalHistory::query()
            ->where('patient_id', $patient->id)
            ->where('category', $data['category'])
            ->whereRaw('lower(title) = ?', [mb_strtolower($title)])
            ->when($entry, fn ($query) => $query->whereKeyNot($entry->getKey()))
            ->exists();

        if ($duplicate) {
            throw ValidationException::withMessages([
                'title' => "\"{$title}\" is already on this patient's history. Edit the existing entry instead.",
            ]);
        }

        $attributes = [
            'category'   => $data['category'],
            'title'      => $title,
            'status'     => $data['status'],
            'severity'   => $data['severity'] ?? null,
            'since_year' => $data['since_year'] ?? null,
            'notes'      => $data['notes'] ?? null,
            'updated_by' => $user->id,
        ];

        if ($entry !== null) {
            $entry->update($attributes);

            return $entry;
        }

        return PatientMedicalHistory::query()->create([
            ...$attributes,
            'patient_id'  => $patient->id,
            'hospital_id' => $hospital->id,
            'recorded_by' => $user->id,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function formOptions(): array
    {
        return [
            'categories' => MedicalHistoryCategory::options(),
            'statuses'   => $this->options(PatientMedicalHistory::STATUSES),
            'severities' => $this->options(PatientMedicalHistory::SEVERITIES),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Hospital $hospital, PatientMedicalHistory $entry): array
    {
        $recorder = $entry->recorder;

        return [
            'id'            => $entry->id,
            'category'      => $entry->category->value,
            'title'         => $entry->title,
            'status'        => $entry->status,
            'statusLabel'   => PatientMedicalHistory::STATUSES[$entry->status] ?? ucfirst($entry->status),
            'severity'      => $entry->severity,
            'severityLabel' => $entry->severity ? (PatientMedicalHistory::SEVERITIES[$entry->severity] ?? ucfirst($entry->severity)) : null,
            'sinceYear'     => $entry->since_year,
            'notes'         => $entry->notes,
            'recordedAt'    => $entry->hospital?->hospital_name ?? 'Another hospital',
            'recordedBy'    => $recorder ? (trim($recorder->first_name.' '.$recorder->last_name) ?: $recorder->name) : null,
            'updatedOn'     => $entry->updated_at?->format('j M Y'),
            'canEdit'       => $entry->hospital_id === $hospital->id,
        ];
    }

    /**
     * @param  array<string, string>  $labels
     * @return list<array{value: string, label: string}>
     */
    private function options(array $labels): array
    {
        return collect($labels)
            ->map(fn (string $label, string $value): array => ['value' => $value, 'label' => $label])
            ->values()
            ->all();
    }
}
