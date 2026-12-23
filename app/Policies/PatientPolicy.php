<?php

namespace App\Policies;

use App\Models\Patient;
use App\Models\PatientCaregiver;
use App\Models\Prescription;
use App\Models\User;

class PatientPolicy
{
    /**
     * Clinic staff may open any patient's records; anyone else only those linked to their own account.
     */
    public function access(User $user, ?Patient $patient = null): bool
    {
        return $user->hasAnyRole(['Admin', 'Doctor', 'Assistant'])
            || ($patient?->user_id !== null && (int) $patient->user_id === (int) $user->id);
    }

    /**
     * A doctor corrects the details of the people they treat, or of someone nobody has treated yet.
     */
    public function change(User $user, Patient $patient): bool
    {
        if ($patient->user_id !== null && (int) $patient->user_id === (int) $user->id) {
            return true;
        }

        return $user->hasAnyRole(['Doctor', 'Assistant']) && (
            Patient::query()->whereKey($patient->id)->treatedBy($user->id)->exists()
            || (! $patient->appointments()->exists() && ! $patient->prescriptions()->exists())
        );
    }

    /**
     * A patient's file holds the work of every doctor they saw, so only an administrator removes it.
     */
    public function remove(User $user, Patient $patient): bool
    {
        return $user->hasRole('Admin');
    }

    /**
     * Only the doctor who wrote a prescription, or an administrator, may delete it.
     */
    public function deletePrescription(User $user, Prescription $prescription): bool
    {
        return $user->hasRole('Admin')
            || ($user->hasRole('Doctor') && (int) $prescription->doctor_id === (int) $user->id);
    }

    /**
     * Everyone who may open the patient's records, plus family and caregivers the patient has shared active prescriptions with.
     */
    public function viewPrescription(User $user, Prescription $prescription): bool
    {
        return $this->access($user, $prescription->patient)
            || ($prescription->status === 'issued' && PatientCaregiver::query()
                ->where('patient_id', $prescription->patient_id)
                ->where('user_id', $user->id)
                ->whereNotNull('accepted_at')
                ->exists());
    }

    /**
     * Doctors do not use the patient forms: they add a new patient while writing a prescription.
     */
    public function register(User $user): bool
    {
        return $user->hasRole('Admin') || ! $user->hasRole('Doctor');
    }
}
