<?php

namespace App\Services\Patients;

use App\Models\Patient;
use App\Models\PatientMedication;
use App\Models\Prescription;
use App\Models\User;
use App\Notifications\PatientAccountInvitation;
use App\Services\Auth\LoginIdentity;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Manoar\QrCode\Facades\QrCode;
use Spatie\Permission\Models\Role;
use Throwable;

/**
 * Registers a new patient from the prescription page, and lets that patient
 * open the account made for them with a private link that works once.
 */
class PatientActivationService
{
    public const DAYS = 7;

    public function __construct(
        private readonly PatientNumberService $numbers,
        private readonly PrescriptionImportService $prescriptions,
    ) {}

    /**
     * @param  array{name: string, phone: string, gender: string, age?: int|null, date_of_birth?: string|null, email?: string|null}  $data
     */
    public function register(array $data): Patient
    {
        $birthday = $data['date_of_birth'] ?? null;
        $patient = DB::transaction(fn (): Patient => Patient::query()->create([
            'patient_number' => $this->numbers->generate(),
            'name'           => $data['name'],
            'phone'          => LoginIdentity::mobile($data['phone']),
            'email'          => $data['email'] ?? null,
            'gender'         => $data['gender'],
            'date_of_birth'  => $birthday,
            'age'            => (string) ($birthday ? (int) Carbon::parse($birthday)->diffInYears(now()) : $data['age']),
        ]));

        if ($patient->email) {
            defer(function () use ($patient): void {
                try {
                    Notification::route('mail', $patient->email)
                        ->notify(new PatientAccountInvitation($patient->name, $this->link($patient), self::DAYS));
                } catch (Throwable $error) {
                    report($error);
                }
            });
        }

        return $patient;
    }

    public function link(Patient $patient): string
    {
        return URL::temporarySignedRoute('patient-account.show', now()->addDays(self::DAYS), ['patient' => $patient->uuid]);
    }

    /**
     * What the doctor shows the patient, or null once the account is in use.
     *
     * @return array{link: string, qr: string, days: int}|null
     */
    public function invitation(Patient $patient): ?array
    {
        if ($patient->user_id !== null) {
            return null;
        }

        $link = $this->link($patient);

        return ['link' => $link, 'qr' => QrCode::size(300)->margin(3)->generateDataUri($link), 'days' => self::DAYS];
    }

    public function createAccount(Patient $patient, string $email, string $password): User
    {
        $user = DB::transaction(function () use ($patient, $email, $password): User {
            $patient = $this->lockUnused($patient);
            $mobile = LoginIdentity::mobile($patient->phone);
            $isFree = $mobile !== null && ! User::query()->whereIn('mobile', [$mobile, "88{$mobile}", "+88{$mobile}"])->exists();
            [$firstName, $lastName] = [...explode(' ', trim($patient->name), 2), ''];
            $user = User::query()->create([
                'first_name' => $firstName,
                'last_name'  => $lastName,
                'email'      => $email,
                'mobile'     => $isFree ? $mobile : null,
                'password'   => $password,
            ]);
            $user->syncRoles([Role::findByName('Patient', 'web')]);
            $patient->update(['user_id' => $user->id, 'email' => $email]);
            $this->addCurrentPrescriptions($patient);

            return $user;
        });
        event(new Registered($user));

        return $user;
    }

    /**
     * For a patient who already signs in but whose own patient record is still empty.
     */
    public function linkTo(Patient $patient, User $user): void
    {
        DB::transaction(function () use ($patient, $user): void {
            User::query()->whereKey($user->id)->lockForUpdate()->first();

            $own = $user->patient()->lockForUpdate()->first();

            if ($own !== null && ! $own->isUntouched()) {
                throw ValidationException::withMessages(['account' => 'Your account already has a patient record.']);
            }

            $patient = $this->lockUnused($patient);
            $own?->delete();
            $patient->update(['user_id' => $user->id]);
            $this->addCurrentPrescriptions($patient);
        });
    }

    /**
     * Starts the medicines and reminders of each doctor's newest prescription, as scanning it
     * would, unless another account already took it.
     */
    private function addCurrentPrescriptions(Patient $patient): void
    {
        $patient->prescriptions()->where('status', 'issued')->with('medications:id,prescription_id')->latest('id')->get()
            ->unique('doctor_id')
            ->reject(fn (Prescription $prescription): bool => PatientMedication::withTrashed()
                ->whereIn('prescription_medicine_id', $prescription->medications->pluck('id'))
                ->exists())
            ->each(fn (Prescription $prescription) => $this->prescriptions->import($prescription, $patient));
    }

    private function lockUnused(Patient $patient): Patient
    {
        $patient = Patient::query()->whereKey($patient->id)->lockForUpdate()->firstOrFail();
        abort_if($patient->user_id !== null, 410, 'This link has already been used. Sign in instead.');

        return $patient;
    }
}
