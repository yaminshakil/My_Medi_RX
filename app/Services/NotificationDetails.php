<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\Hospital;
use App\Models\Pharmacy;
use App\Models\PharmacyPrescriptionOrder;
use App\Models\Prescription;
use App\Models\User;
use App\Services\Admin\Staff;
use Closure;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Collection;

/**
 * The record a notification is about, as it is now: who, when and in what state.
 *
 * @phpstan-type Detail array{name: string, kind: 'text'|'date'|'time'|'status', value: string}
 */
class NotificationDetails
{
    /**
     * Only records this person may still see are read.
     *
     * @param  Collection<int, DatabaseNotification>  $notifications
     * @return array<string, list<Detail>> By notification id
     */
    public function for(User $user, Collection $notifications): array
    {
        $details = [];
        $subjects = $notifications
            ->map(fn (DatabaseNotification $notification): ?array => $this->subject($notification))
            ->filter()
            ->groupBy('kind');

        foreach ($subjects as $kind => $group) {
            [$query, $key, $describe] = $this->source($user, $kind);

            if ($query === null) {
                continue;
            }

            $records = $query->whereIn($key, $group->pluck('key')->unique())->get()->keyBy($key);

            foreach ($group as $subject) {
                if ($records->has($subject['key'])) {
                    $details[$subject['id']] = $this->fill($describe($records[$subject['key']]));
                }
            }
        }

        return $details;
    }

    /**
     * Most notifications name their record only in their link.
     *
     * @return array{id: string, kind: string, key: string}|null
     */
    private function subject(DatabaseNotification $notification): ?array
    {
        $data = $notification->data;
        $link = (string) ($data['actionRoute'] ?? $data['url'] ?? '');

        [$kind, $key] = match (true) {
            isset($data['appointment_id'])                                                => ['appointment', $data['appointment_id']],
            isset($data['prescription_id'])                                               => ['prescription', $data['prescription_id']],
            isset($data['user_id'])                                                       => ['user', $data['user_id']],
            preg_match('~^/admin/hospitals/([\w-]+)/verification$~', $link, $found) === 1 => ['hospital', $found[1]],
            preg_match('~^/admin/doctor-verifications/(\d+)$~', $link, $found) === 1      => ['doctor', $found[1]],
            preg_match('~^/admin/pharmacies/(\d+)$~', $link, $found) === 1                => ['pharmacy', $found[1]],
            preg_match('~^/pharmacy/prescriptions/(\d+)$~', $link, $found) === 1          => ['order', $found[1]],
            default                                                                       => [null, null],
        };

        return $kind === null ? null : ['id' => $notification->id, 'kind' => $kind, 'key' => (string) $key];
    }

    /**
     * @return array{0: Builder<covariant Model>|null, 1: string, 2: Closure}
     */
    private function source(User $user, string $kind): array
    {
        return match ($kind) {
            'appointment' => [
                Appointment::query()->with(['patient', 'chamber'])->where('doctor_id', $user->id),
                'id',
                fn (Appointment $appointment): array => [
                    ['patient', 'text', $appointment->patient?->name],
                    ['phone', 'text', $appointment->patient?->phone],
                    ['date', 'date', $appointment->appointment_date],
                    ['time', 'time', $appointment->appointment_time],
                    ['chamber', 'text', $appointment->chamber?->name],
                    ['number', 'text', $appointment->appointment_number],
                    ['status', 'status', $appointment->status],
                ],
            ],
            'prescription' => [
                Prescription::query()->with('doctor')->withCount('medications')
                    ->whereHas('patient', fn (Builder $query) => $query->where('user_id', $user->id)),
                'id',
                fn (Prescription $prescription): array => [
                    ['doctor', 'text', $prescription->doctor?->name],
                    ['number', 'text', $prescription->prescription_number],
                    ['date', 'date', $prescription->created_at],
                    ['medicines', 'text', $prescription->medications_count],
                    ['followup', 'date', $prescription->followup_date],
                    ['status', 'status', $prescription->status],
                ],
            ],
            'order' => [
                PharmacyPrescriptionOrder::query()->with('prescription.patient', 'prescription.doctor')
                    ->whereHas('pharmacy', fn (Builder $query) => $query->where('user_id', $user->id)),
                'id',
                fn (PharmacyPrescriptionOrder $order): array => [
                    ['number', 'text', $order->prescription?->prescription_number],
                    ['patient', 'text', $order->prescription?->patient?->name],
                    ['doctor', 'text', $order->prescription?->doctor?->name],
                    ['received', 'date', $order->received_at],
                    ['status', 'status', $order->status],
                ],
            ],
            'user' => [
                Staff::isAdmin($user) ? User::query()->with('roles') : null,
                'id',
                fn (User $account): array => [
                    ['name', 'text', $account->name],
                    ['role', 'text', $account->roles->first()?->name],
                    ['email', 'text', $account->email],
                    ['phone', 'text', $account->mobile],
                    ['status', 'status', $account->status],
                ],
            ],
            'hospital' => [
                Hospital::query()->unless(
                    Staff::can($user, 'staff.facilities.verify'),
                    fn (Builder $query) => $query->where('created_by', $user->id),
                ),
                'uuid',
                fn (Hospital $hospital): array => [
                    ['name', 'text', $hospital->hospital_name],
                    ['registration', 'text', $hospital->registration_no],
                    ['phone', 'text', $hospital->mobile_number],
                    ['address', 'text', $hospital->address],
                    ['status', 'status', $hospital->verification_status],
                ],
            ],
            'doctor' => [
                Staff::can($user, 'staff.doctors.verify') ? Doctor::query()->with('user') : null,
                'id',
                fn (Doctor $doctor): array => [
                    ['name', 'text', $doctor->user?->name],
                    ['bmdc', 'text', $doctor->registration_no],
                    ['phone', 'text', $doctor->phone],
                    ['status', 'status', $doctor->verification_status],
                ],
            ],
            'pharmacy' => [
                Staff::can($user, 'staff.facilities.verify') ? Pharmacy::query()->with('owner') : null,
                'id',
                fn (Pharmacy $pharmacy): array => [
                    ['name', 'text', $pharmacy->name],
                    ['owner', 'text', $pharmacy->owner?->name],
                    ['phone', 'text', $pharmacy->phone],
                    ['status', 'status', $pharmacy->status],
                ],
            ],
        };
    }

    /**
     * What is not known is left out.
     *
     * @param  list<array{0: string, 1: string, 2: mixed}>  $rows
     * @return list<Detail>
     */
    private function fill(array $rows): array
    {
        return collect($rows)
            ->filter(fn (array $row): bool => filled($row[2]))
            ->map(fn (array $row): array => [
                'name'  => $row[0],
                'kind'  => $row[1],
                'value' => match (true) {
                    $row[1] === 'time'                                         => $row[2]->format('H:i:s'),
                    $row[1] === 'date' && $row[2] instanceof DateTimeInterface => $row[2]->format('Y-m-d'),
                    default                                                    => (string) $row[2],
                },
            ])
            ->values()->all();
    }
}
