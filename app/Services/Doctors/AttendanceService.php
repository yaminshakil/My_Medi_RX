<?php

namespace App\Services\Doctors;

use App\Models\DoctorAttendance;
use App\Models\Hospital;
use App\Models\User;
use App\Services\Security\PasskeyService;
use Illuminate\Contracts\Session\Session;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Records a doctor's arrival and departure, only from inside the hospital's
 * area and only after the device has checked their fingerprint or face.
 */
class AttendanceService
{
    /** A location less exact than this could be a different building. */
    public const WORST_ACCURACY = 100;

    /** An unfinished visit older than this was forgotten, and no longer blocks a new one. */
    private const LONGEST_VISIT_HOURS = 24;

    private const EARTH_RADIUS = 6371000;

    public function __construct(private readonly PasskeyService $passkeys) {}

    /**
     * Hospitals where the doctor has a chamber, a department or a duty.
     *
     * @return Collection<int, Hospital>
     */
    public function hospitals(User $doctor): Collection
    {
        return Hospital::query()
            ->where(fn (Builder $query) => $query
                ->whereIn('id', $doctor->chambers()->whereNull('ended_at')->select('hospital_id'))
                ->orWhereIn('id', $doctor->departments()->select('departments.hospital_id'))
                ->orWhereIn('id', DB::table('doctor_rosters')->whereNull('deleted_at')->where('doctor_id', $doctor->id)->select('hospital_id')))
            ->orderBy('hospital_name')
            ->get(['id', 'hospital_name', 'address', 'latitude', 'longitude', 'attendance_radius']);
    }

    /**
     * The doctor's hospitals and latest visits.
     *
     * @return array<string, mixed>
     */
    public function overview(User $doctor): array
    {
        return [
            'hasDevice' => $doctor->passkeys()->exists(),
            'openId'    => $this->open($doctor)?->id,
            'hospitals' => $this->hospitals($doctor)->map(fn (Hospital $hospital): array => [
                'id'          => $hospital->id,
                'name'        => $hospital->hospital_name,
                'address'     => $hospital->address,
                'radius'      => $hospital->attendance_radius,
                'hasLocation' => $hospital->latitude !== null && $hospital->longitude !== null,
            ])->values(),
            'visits' => DoctorAttendance::query()
                ->with('hospital:id,hospital_name')
                ->where('doctor_id', $doctor->id)
                ->latest('checked_in_at')
                ->limit(30)
                ->get()
                ->map(fn (DoctorAttendance $visit): array => [
                    'id'             => $visit->id,
                    'hospital'       => $visit->hospital?->hospital_name,
                    'checked_in_at'  => $visit->checked_in_at->toIso8601String(),
                    'checked_out_at' => $visit->checked_out_at?->toIso8601String(),
                ]),
        ];
    }

    public function open(User $doctor): ?DoctorAttendance
    {
        return DoctorAttendance::query()
            ->where('doctor_id', $doctor->id)
            ->whereNull('checked_out_at')
            ->where('checked_in_at', '>=', now()->subHours(self::LONGEST_VISIT_HOURS))
            ->latest('checked_in_at')
            ->first();
    }

    /**
     * @param  array{latitude: float, longitude: float, accuracy: float}  $place
     * @param  array{credential_id: string, client_data: string, authenticator_data: string, signature: string}  $device
     */
    public function checkIn(User $doctor, int $hospitalId, array $place, array $device, Session $session): DoctorAttendance
    {
        $hospital = $this->hospitals($doctor)->find($hospitalId);

        if ($hospital === null) {
            throw ValidationException::withMessages(['hospital_id' => 'You are not listed at this hospital.']);
        }

        $distance = $this->distanceInside($hospital, $place);
        $this->passkeys->verify($doctor, $session, $device);

        return DB::transaction(function () use ($doctor, $hospital, $place, $distance): DoctorAttendance {
            User::query()->whereKey($doctor->id)->lockForUpdate()->first();

            if ($this->open($doctor) !== null) {
                throw ValidationException::withMessages(['attendance' => 'You are already checked in. Check out first.']);
            }

            return DoctorAttendance::query()->create([
                'doctor_id'         => $doctor->id,
                'hospital_id'       => $hospital->id,
                'checked_in_at'     => now(),
                'check_in_distance' => $distance,
                'check_in_accuracy' => (int) ceil($place['accuracy']),
            ]);
        });
    }

    /**
     * @param  array{latitude: float, longitude: float, accuracy: float}  $place
     * @param  array{credential_id: string, client_data: string, authenticator_data: string, signature: string}  $device
     */
    public function checkOut(User $doctor, array $place, array $device, Session $session): DoctorAttendance
    {
        $visit = $this->open($doctor);

        if ($visit === null) {
            throw ValidationException::withMessages(['attendance' => 'You are not checked in.']);
        }

        $distance = $this->distanceInside($visit->hospital, $place);
        $this->passkeys->verify($doctor, $session, $device);

        return DB::transaction(function () use ($visit, $place, $distance): DoctorAttendance {
            $visit = DoctorAttendance::query()->whereKey($visit->id)->lockForUpdate()->firstOrFail();

            if ($visit->checked_out_at !== null) {
                throw ValidationException::withMessages(['attendance' => 'You are not checked in.']);
            }

            $visit->update([
                'checked_out_at'     => now(),
                'check_out_distance' => $distance,
                'check_out_accuracy' => (int) ceil($place['accuracy']),
            ]);

            return $visit;
        });
    }

    /**
     * Meters from the hospital, refusing anyone outside its area.
     *
     * @param  array{latitude: float, longitude: float, accuracy: float}  $place
     */
    private function distanceInside(Hospital $hospital, array $place): int
    {
        if ($hospital->latitude === null || $hospital->longitude === null) {
            throw ValidationException::withMessages(['location' => 'This hospital has not set its location yet. Ask the hospital to set it on its attendance page.']);
        }

        if ($place['accuracy'] > self::WORST_ACCURACY) {
            throw ValidationException::withMessages(['location' => 'Your location is not exact enough. Turn on GPS, go near a window and try again.']);
        }

        $distance = (int) round($this->distance((float) $hospital->latitude, (float) $hospital->longitude, $place['latitude'], $place['longitude']));

        if ($distance > $hospital->attendance_radius) {
            $away = $distance >= 1000 ? round($distance / 1000, 1).' km' : "{$distance} m";

            throw ValidationException::withMessages(['location' => "You are {$away} from {$hospital->hospital_name}. Attendance works only within {$hospital->attendance_radius} m."]);
        }

        return $distance;
    }

    private function distance(float $fromLatitude, float $fromLongitude, float $toLatitude, float $toLongitude): float
    {
        $half = sin(deg2rad($toLatitude - $fromLatitude) / 2) ** 2
            + cos(deg2rad($fromLatitude)) * cos(deg2rad($toLatitude)) * sin(deg2rad($toLongitude - $fromLongitude) / 2) ** 2;

        return 2 * self::EARTH_RADIUS * asin(min(1.0, sqrt($half)));
    }
}
