<?php

namespace App\Services\Hospitals;

use App\Models\Appointment;
use App\Models\DischargeSummary;
use App\Models\Hospital;
use App\Models\Patient;
use App\Models\PatientDocument;
use App\Models\PatientMedicalHistory;
use App\Models\Prescription;
use App\Models\QueueToken;
use App\Modules\BloodBank\Models\BloodIssue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * Which patients a hospital may look up.
 *
 * A patient is "known" to a hospital once they have had an appointment, a
 * queue token, a prescription, blood, a document, a discharge summary or a medical
 * history entry there.
 * Partial matches (part of a name or phone) only cover known patients; any
 * other patient can only be found by their exact phone or patient number, so
 * the search cannot be used to browse every patient on the platform.
 */
class HospitalPatients
{
    /**
     * The ids of every patient known to the hospital, as a sub-query.
     */
    public function knownIds(Hospital $hospital): QueryBuilder
    {
        $chamberIds = $hospital->chambers()->select('id');

        return Appointment::query()->whereIn('chamber_id', $chamberIds)->select('patient_id')->toBase()
            ->union(Prescription::query()->whereIn('chamber_id', $chamberIds)->select('patient_id')->toBase())
            ->union(QueueToken::query()->where('hospital_id', $hospital->id)->select('patient_id')->toBase())
            ->union(PatientDocument::query()->where('hospital_id', $hospital->id)->select('patient_id')->toBase())
            ->union(BloodIssue::query()->where('hospital_id', $hospital->id)->select('patient_id')->toBase())
            ->union(DischargeSummary::query()->where('hospital_id', $hospital->id)->select('patient_id')->toBase())
            ->union(PatientMedicalHistory::query()->where('hospital_id', $hospital->id)->select('patient_id')->toBase());
    }

    public function isKnown(Hospital $hospital, Patient $patient): bool
    {
        return Patient::query()->whereKey($patient->id)->whereIn('id', $this->knownIds($hospital))->exists();
    }

    /**
     * Known patients, filtered by a search term when one is given. With a term,
     * an exact phone or patient number also finds patients new to the hospital.
     *
     * @return Builder<Patient>
     */
    public function search(Hospital $hospital, ?string $term): Builder
    {
        $term = trim((string) $term);
        $knownIds = $this->knownIds($hospital);

        if ($term === '') {
            return Patient::query()->whereIn('id', $knownIds);
        }

        return Patient::query()->where(function (Builder $query) use ($term, $knownIds): void {
            $query->where(function (Builder $exact) use ($term): void {
                $exact->where('phone', $term)->orWhere('patient_number', $term);
            })->orWhere(function (Builder $partial) use ($term, $knownIds): void {
                $partial->whereIn('id', $knownIds)
                    ->where(function (Builder $match) use ($term): void {
                        $match->where('name', 'like', "%{$term}%")
                            ->orWhere('phone', 'like', "%{$term}%")
                            ->orWhere('patient_number', 'like', "%{$term}%");
                    });
            });
        });
    }
}
