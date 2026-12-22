<?php

namespace App\Services\Hospitals;

use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\DoctorAvailability;
use App\Models\DoctorChamber;
use App\Models\DoctorRoster;
use App\Models\Hospital;
use App\Models\User;
use App\Notifications\AddedToHospital;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

/**
 * The doctors who work at a hospital: they have a chamber there that has not
 * ended, or belong to one of its departments.
 *
 * @phpstan-type DoctorDetails array{
 *     registration_no: string, name?: string, email?: string, phone?: ?string, gender?: ?string,
 *     qualification?: ?string, specialization?: ?string, designation?: ?string,
 *     department_id?: ?int, room_number?: ?string, extension_number?: ?string,
 *     fee: numeric, followup_fee?: ?numeric,
 *     schedules: list<array{day: string, start_time: string, end_time: string, slot_duration: int}>
 * }
 */
class HospitalDoctors
{
    /**
     * @return Builder<User>
     */
    public function query(Hospital $hospital): Builder
    {
        return User::query()->where(fn (Builder $query) => $query
            ->whereIn('id', $hospital->chambers()->whereNull('ended_at')->select('doctor_id'))
            ->orWhereIn('id', DB::table('department_doctor')
                ->join('departments', 'departments.id', '=', 'department_doctor.department_id')
                ->where('departments.hospital_id', $hospital->id)
                ->whereNull('departments.deleted_at')
                ->select('department_doctor.user_id')));
    }

    public function find(Hospital $hospital, int $doctorId): User
    {
        return $this->query($hospital)->findOrFail($doctorId);
    }

    /** The hospital may correct a profile it made until the doctor starts using the account. */
    public function mayEditProfile(Hospital $hospital, User $doctor): bool
    {
        return $doctor->email_verified_at === null && $doctor->doctor?->registered_by_hospital_id === $hospital->id;
    }

    /**
     * Lists an existing doctor at the hospital, or makes an account for a new one.
     *
     * @param  DoctorDetails  $data
     */
    public function add(Hospital $hospital, array $data): User
    {
        $isNew = false;

        $doctor = DB::transaction(function () use ($hospital, $data, &$isNew): User {
            $doctor = Doctor::query()->where('registration_no', $data['registration_no'])->first()?->user;

            if ($doctor !== null && $this->query($hospital)->whereKey($doctor->id)->exists()) {
                throw ValidationException::withMessages(['registration_no' => 'This doctor is already on your list.']);
            }

            if ($doctor === null) {
                $isNew = true;
                $doctor = $this->createAccount($hospital, $data);
            }

            $this->saveWork($hospital, $doctor, $data);

            return $doctor;
        });

        $this->invite($hospital, $doctor, $isNew);

        return $doctor;
    }

    /**
     * @param  DoctorDetails  $data
     */
    public function update(Hospital $hospital, User $doctor, array $data): void
    {
        DB::transaction(function () use ($hospital, $doctor, $data): void {
            if ($this->mayEditProfile($hospital, $doctor)) {
                $doctor->update(['name' => $data['name']]);
                $doctor->doctor->update($this->profile($data));
            }

            $this->saveWork($hospital, $doctor, $data);
        });
    }

    /** Past visits, prescriptions and reports stay; only future work ends. */
    public function remove(Hospital $hospital, User $doctor): void
    {
        $chambers = $hospital->chambers()->where('doctor_id', $doctor->id);

        $upcoming = Appointment::query()
            ->whereIn('chamber_id', (clone $chambers)->select('id'))
            ->whereDate('appointment_date', '>=', today())
            ->whereIn('status', ['pending', 'confirmed'])
            ->count();

        if ($upcoming > 0) {
            throw ValidationException::withMessages([
                'doctor' => "This doctor still has {$upcoming} upcoming ".Str::plural('appointment', $upcoming).'. Cancel or complete them first.',
            ]);
        }

        DB::transaction(function () use ($hospital, $doctor, $chambers): void {
            $chambers->whereNull('ended_at')->update(['ended_at' => now()]);
            $doctor->departments()->detach($hospital->departments()->pluck('id'));
            DoctorAvailability::query()->where('hospital_id', $hospital->id)->where('doctor_id', $doctor->id)->delete();
            DoctorRoster::query()
                ->where('hospital_id', $hospital->id)
                ->where('doctor_id', $doctor->id)
                ->whereDate('roster_date', '>', today())
                ->delete();
        });
    }

    /** Sent after the response, so a slow or broken mail server does not block the page. */
    public function invite(Hospital $hospital, User $doctor, bool $withPassword): void
    {
        defer(fn () => rescue(fn () => $doctor->notify(new AddedToHospital(
            $hospital,
            $withPassword ? Password::broker()->createToken($doctor) : null,
        ))));
    }

    /**
     * @param  DoctorDetails  $data
     */
    private function createAccount(Hospital $hospital, array $data): User
    {
        $doctor = User::query()->create([
            'name'     => $data['name'],
            'email'    => $data['email'],
            'password' => Str::password(40),
        ]);
        $doctor->syncRoles([Role::findByName('Doctor', 'web')]);

        (new Doctor)->forceFill([
            ...$this->profile($data),
            'user_id'                   => $doctor->id,
            'registration_no'           => $data['registration_no'],
            'working_institute'         => $hospital->hospital_name,
            'active'                    => true,
            'registered_by_hospital_id' => $hospital->id,
        ])->save();

        return $doctor;
    }

    /**
     * @param  DoctorDetails  $data
     * @return array<string, ?string>
     */
    private function profile(array $data): array
    {
        return [
            'phone'          => $data['phone'] ?? null,
            'gender'         => $data['gender'] ?? null,
            'qualification'  => $data['qualification'] ?? null,
            'specialization' => $data['specialization'] ?? null,
            'designation'    => $data['designation'] ?? null,
        ];
    }

    /**
     * The chamber holds the visiting days and fees that booking uses.
     *
     * @param  DoctorDetails  $data
     */
    private function saveWork(Hospital $hospital, User $doctor, array $data): void
    {
        $chamber = $hospital->chambers()->where('doctor_id', $doctor->id)->orderByRaw('ended_at is null desc')->first();
        $work = [
            'schedules'    => array_values($data['schedules']),
            'fee'          => $data['fee'],
            'followup_fee' => $data['followup_fee'] ?? $data['fee'],
        ];

        if ($chamber !== null) {
            $chamber->forceFill([...$work, 'ended_at' => null])->save();
        } else {
            $profile = $doctor->doctor()->first();
            $lines = array_filter([$profile?->qualification, $profile?->designation, $profile?->specialization]);

            DoctorChamber::query()->create([
                ...$work,
                'hospital_id'  => $hospital->id,
                'doctor_id'    => $doctor->id,
                'user_id'      => $doctor->id,
                'name'         => $hospital->hospital_name,
                'city'         => DB::table('districts')->where('id', $hospital->district_id)->value('name') ?? '',
                'address'      => $hospital->address,
                'header_left'  => '<h3>'.e($doctor->name).'</h3><p>'.implode('<br>', array_map(e(...), $lines)).'</p>',
                'header_right' => '<p>'.e($hospital->hospital_name).'<br>'.e($hospital->address).'</p>',
                'footer_info'  => '<p>'.e($hospital->mobile_number).'</p>',
                // The doctor's own choice of current chamber stays as it is.
                'is_active' => ! DoctorChamber::query()->where('doctor_id', $doctor->id)->where('is_active', true)->exists(),
            ]);
        }

        if (! empty($data['department_id'])) {
            $hospital->departments()->findOrFail($data['department_id'])->doctors()->syncWithoutDetaching([
                $doctor->id => [
                    'room_number'      => $data['room_number'] ?? null,
                    'extension_number' => $data['extension_number'] ?? null,
                    'status'           => true,
                ],
            ]);
        }
    }
}
