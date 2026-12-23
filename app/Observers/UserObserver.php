<?php

namespace App\Observers;

use App\Models\AiChatSession;
use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\DoctorAvailability;
use App\Models\DoctorChamber;
use App\Models\DoctorRoster;
use App\Models\MenstrualCycleProfile;
use App\Models\Patient;
use App\Models\PatientCaregiver;
use App\Models\Pharmacy;
use App\Models\PregnancyProfile;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Closing an account ends its access and frees its email and mobile number.
 * What doctors, hospitals and pharmacies recorded stays, as a medical record must.
 */
class UserObserver
{
    public function deleted(User $user): void
    {
        if ($user->isForceDeleting()) {
            return;
        }

        DB::transaction(function () use ($user): void {
            $this->endAccess($user);
            $this->endWork($user);

            PatientCaregiver::query()->where('user_id', $user->id)->delete();
            AiChatSession::query()->where('user_id', $user->id)->delete();
            MenstrualCycleProfile::withTrashed()->where('user_id', $user->id)->forceDelete();
            PregnancyProfile::withTrashed()->where('user_id', $user->id)->forceDelete();

            foreach (Patient::withTrashed()->where('user_id', $user->id)->get() as $patient) {
                $patient->caregivers()->delete();
                $patient->backups()->delete();
                $patient->forceFill(['user_id' => null])->save();
            }
        });
    }

    private function endAccess(User $user): void
    {
        User::withTrashed()->whereKey($user->id)->toBase()->update([
            'email'             => "deleted-{$user->id}@account.invalid",
            'mobile'            => null,
            'google_id'         => null,
            'email_verified_at' => null,
            'remember_token'    => null,
            'password'          => bcrypt(Str::random(40)),
            'status'            => 'inactive',
        ]);

        $user->firebaseDeviceTokens()->delete();
        $user->pushSubscriptions()->delete();
        $user->passkeys()->delete();
        $user->tokens()->delete();
        DB::table('sessions')->where('user_id', $user->id)->delete();
    }

    /** Nobody can book or be sent to someone who has left. */
    private function endWork(User $user): void
    {
        Appointment::query()
            ->where('doctor_id', $user->id)
            ->whereDate('appointment_date', '>=', today())
            ->whereIn('status', ['pending', 'confirmed'])
            ->update(['status' => 'cancelled']);

        DoctorChamber::query()->where('doctor_id', $user->id)->update(['is_active' => false, 'ended_at' => now()]);
        DoctorAvailability::query()->where('doctor_id', $user->id)->delete();
        DoctorRoster::query()->where('doctor_id', $user->id)->whereDate('roster_date', '>', today())->delete();
        DB::table('department_doctor')->where('user_id', $user->id)->delete();
        DB::table('doctor_specialty')->where('doctor_id', $user->id)->delete();
        Doctor::query()->where('user_id', $user->id)->delete();
        Pharmacy::query()->where('user_id', $user->id)->update(['status' => 'suspended']);
    }
}
