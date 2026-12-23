<?php

namespace App\Services\Patients;

use App\Models\MedicationSchedule;
use App\Models\Patient;
use App\Models\PatientCaregiver;
use App\Models\PatientMedication;
use App\Models\Prescription;
use App\Models\User;
use App\Notifications\CaregiverInvitation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Lets a patient share a read-only view of their medicines with family or a caregiver.
 */
class FamilyAccessService
{
    private const MOST_CAREGIVERS = 10;

    public function __construct(private readonly MedicationDayDetailsService $day) {}

    /**
     * Whom the patient shares with, and who shares with this account.
     *
     * @return array<string, mixed>
     */
    public function overview(User $user): array
    {
        $patient = $this->patient($user);

        return [
            'hasProfile' => $patient !== null,
            'caregivers' => $patient ? $patient->caregivers()->with('user:id,name')->latest('id')->get()
                ->map(fn (PatientCaregiver $caregiver): array => [
                    'id'           => $caregiver->id,
                    'name'         => $caregiver->user?->name,
                    'email'        => $caregiver->email,
                    'relationship' => $caregiver->relationship,
                    'accepted'     => $caregiver->accepted_at !== null,
                ]) : [],
            'shared' => PatientCaregiver::query()
                ->with('patient:id,name')
                ->whereHas('patient')
                ->where(fn (Builder $query) => $query
                    ->where('user_id', $user->id)
                    ->orWhere(fn (Builder $query) => $query->whereNull('accepted_at')->where('email', strtolower($user->email))))
                ->latest('id')
                ->get()
                ->map(fn (PatientCaregiver $caregiver): array => [
                    'id'       => $caregiver->id,
                    'name'     => $caregiver->patient->name,
                    'accepted' => $caregiver->accepted_at !== null,
                ]),
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function invite(User $user, array $input): PatientCaregiver
    {
        $input['email'] = strtolower(trim((string) ($input['email'] ?? '')));
        $data = Validator::validate($input, [
            'email'        => ['required', 'email', 'max:255'],
            'relationship' => ['required', 'string', 'max:50'],
        ]);
        $patient = $this->patient($user);
        abort_if($patient === null, 404);

        if ($data['email'] === strtolower($user->email)) {
            throw ValidationException::withMessages(['email' => 'This is your own email address.']);
        }

        if ($patient->caregivers()->where('email', $data['email'])->exists()) {
            throw ValidationException::withMessages(['email' => 'You already invited this person.']);
        }

        if ($patient->caregivers()->count() >= self::MOST_CAREGIVERS) {
            throw ValidationException::withMessages(['email' => 'You can invite up to '.self::MOST_CAREGIVERS.' people. Remove someone first.']);
        }

        $caregiver = $patient->caregivers()->create($data);
        $name = $patient->name;

        defer(function () use ($data, $name): void {
            try {
                Notification::route('mail', $data['email'])->notify(new CaregiverInvitation($name));
            } catch (Throwable $error) {
                report($error);
            }
        });

        return $caregiver;
    }

    public function accept(User $user, int $caregiver): void
    {
        PatientCaregiver::query()
            ->whereNull('accepted_at')
            ->where('email', strtolower($user->email))
            ->findOrFail($caregiver)
            ->update(['user_id' => $user->id, 'accepted_at' => now()]);
    }

    /**
     * Either side may end it: the patient, or the person who was invited.
     */
    public function end(User $user, int $caregiver): void
    {
        PatientCaregiver::query()
            ->where(fn (Builder $query) => $query
                ->whereIn('patient_id', Patient::query()->where('user_id', $user->id)->select('id'))
                ->orWhere('user_id', $user->id)
                ->orWhere(fn (Builder $query) => $query->whereNull('accepted_at')->where('email', strtolower($user->email))))
            ->findOrFail($caregiver)
            ->delete();
    }

    /**
     * What an accepted caregiver may see.
     *
     * @return array<string, mixed>
     */
    public function shared(User $user, int $caregiver): array
    {
        $access = PatientCaregiver::query()
            ->whereNotNull('accepted_at')
            ->where('user_id', $user->id)
            ->whereHas('patient')
            ->findOrFail($caregiver);
        $patient = $access->patient;

        return [
            'id'            => $access->id,
            'name'          => $patient->name,
            'today'         => $this->day->getDayDetails($patient->id, today()->toDateString())['items'],
            'prescriptions' => $patient->prescriptions()
                ->where('status', 'issued')
                ->with('doctor:id,name')
                ->limit(20)
                ->get()
                ->map(fn (Prescription $prescription): array => [
                    'uuid'          => $prescription->uuid,
                    'number'        => $prescription->prescription_number,
                    'doctor'        => $prescription->doctor?->name,
                    'issued_on'     => $prescription->created_at->toDateString(),
                    'followup_date' => $prescription->followup_date?->toDateString(),
                ]),
            'medicines' => $patient->medications()
                ->where('status', 'active')
                ->with('schedules')
                ->orderBy('medicine_name')
                ->get()
                ->map(fn (PatientMedication $medicine): array => [
                    'id'           => $medicine->id,
                    'name'         => trim($medicine->medicine_name.' '.$medicine->strength),
                    'dosage'       => $medicine->dosage,
                    'instructions' => $medicine->instructions,
                    'end_date'     => $medicine->end_date?->toDateString(),
                    'times'        => $medicine->schedules
                        ->where('is_active', true)
                        ->map(fn (MedicationSchedule $schedule): string => substr((string) $schedule->scheduled_time, 0, 5))
                        ->sort()->values(),
                ]),
        ];
    }

    private function patient(User $user): ?Patient
    {
        return Patient::query()->where('user_id', $user->id)->first();
    }
}
