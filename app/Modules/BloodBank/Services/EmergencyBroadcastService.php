<?php

namespace App\Modules\BloodBank\Services;

use App\Jobs\SendFirebasePushNotification;
use App\Models\Hospital;
use App\Models\User;
use App\Modules\BloodBank\Enums\BloodComponent;
use App\Modules\BloodBank\Enums\BloodGroup;
use App\Modules\BloodBank\Enums\EmergencyStatus;
use App\Modules\BloodBank\Exceptions\BloodBankException;
use App\Modules\BloodBank\Models\BloodDonor;
use App\Modules\BloodBank\Models\EmergencyRequest;
use App\Modules\BloodBank\Notifications\EmergencyBloodRequestNotification;
use App\Modules\BloodBank\Repositories\Contracts\DonorRepositoryInterface;
use App\Modules\BloodBank\Repositories\Contracts\EmergencyRequestRepositoryInterface;
use App\Modules\BloodBank\Support\BloodCompatibility;
use App\Services\WebPush\WebPushService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** One-click emergency request: find compatible verified donors near the hospital and alert them. */
class EmergencyBroadcastService
{
    public function __construct(
        private readonly EmergencyRequestRepositoryInterface $requests,
        private readonly DonorRepositoryInterface $donors,
        private readonly WebPushService $push,
    ) {}

    public function broadcast(User $user, array $data): EmergencyRequest
    {
        $hospital = $user->hospital;

        if (! $hospital) {
            throw new BloodBankException('Your account is not linked to a hospital, so there is no location to search from.');
        }

        return $this->broadcastForHospital($user, $hospital, $data);
    }

    public function broadcastForHospital(User $user, Hospital $hospital, array $data): EmergencyRequest
    {
        if (is_null($hospital->latitude) || is_null($hospital->longitude)) {
            throw new BloodBankException("Add latitude and longitude to {$hospital->hospital_name} before broadcasting requests.");
        }

        $group = BloodGroup::from($data['blood_group']);
        $component = BloodComponent::from($data['component']);
        $radius = min((float) ($data['radius_km'] ?? config('blood-bank.emergency.default_radius_km')), (float) config('blood-bank.emergency.max_radius_km'));

        // Donors whose blood (or plasma/platelets) is compatible with the patient's group.
        $eligibleGroups = BloodCompatibility::donorGroupsFor($group, $component);

        [$request, $donors] = DB::transaction(function () use ($user, $hospital, $data, $group, $component, $radius, $eligibleGroups) {
            $request = $this->requests->create([
                'reference'    => 'EMR-'.now()->format('ymd').'-'.Str::upper(Str::random(5)),
                'hospital_id'  => $hospital->id,
                'requested_by' => $user->id,
                'blood_group'  => $group->value,
                'component'    => $component->value,
                'units_needed' => $data['units_needed'],
                'urgency'      => $data['urgency'],
                'radius_km'    => $radius,
                'note'         => $data['note'] ?? null,
                'status'       => EmergencyStatus::Open->value,
                'broadcast_at' => now(),
                'expires_at'   => now()->addHours(config('blood-bank.emergency.request_ttl_hours')),
            ]);

            $donors = $this->donors->findEligibleNearby(
                $hospital->latitude,
                $hospital->longitude,
                $radius,
                $eligibleGroups,
                config('blood-bank.emergency.max_donors_per_broadcast')
            )->reject(fn (BloodDonor $donor): bool => (int) $donor->user_id === (int) $user->id)->values();

            $this->requests->attachDonors(
                $request,
                $donors->mapWithKeys(function (BloodDonor $donor): array {
                    $channels = [];

                    if ($donor->email) {
                        $channels[] = 'mail';
                    }

                    if ($donor->user?->firebaseDeviceTokens->isNotEmpty() || $donor->user?->pushSubscriptions->isNotEmpty()) {
                        $channels[] = 'push';
                    }

                    if ($extraChannel = config('blood-bank.emergency.extra_channel')) {
                        $channels[] = $extraChannel;
                    }

                    return [$donor->id => [
                        'distance_km' => round((float) $donor->distance_km, 2),
                        'channel'     => implode(',', $channels),
                        'notified_at' => now(),
                    ]];
                })->all()
            );

            $this->requests->update($request, ['donors_notified_count' => $donors->count()]);

            return [$request, $donors];
        });

        // Send only after the transaction commits, so a rollback can never leave donors alerted about a request that does not exist.
        foreach ($donors as $donor) {
            $notification = new EmergencyBloodRequestNotification($request, $donor, (float) $donor->distance_km);
            $donor->notify($notification);

            if ($donor->user) {
                $this->push->notify($donor->user, $this->pushMessage($request, $hospital, (float) $donor->distance_km, $notification, $donor->user->locale));
            }

            foreach ($donor->user?->firebaseDeviceTokens ?? [] as $deviceToken) {
                SendFirebasePushNotification::dispatch(
                    $deviceToken->id,
                    "{$request->urgency->label()}: {$request->blood_group->value} blood needed",
                    "A nearby hospital needs {$request->blood_group->value} blood. Tap to respond.",
                    [
                        'type'       => 'blood_donation_request',
                        'request_id' => (string) $request->id,
                        'action_url' => $notification->responsePageUrl(),
                    ],
                );
            }
        }

        return $request;
    }

    /** @return array<string, mixed> */
    private function pushMessage(EmergencyRequest $request, Hospital $hospital, float $distance, EmergencyBloodRequestNotification $notification, ?string $locale): array
    {
        $group = $request->blood_group->value;

        return [
            'title' => __('reminders.blood_title', ['urgency' => $request->urgency->label(), 'group' => $group], $locale),
            'body'  => __('reminders.blood_message', ['hospital' => $hospital->hospital_name, 'group' => $group, 'km' => number_format($distance, 1)], $locale),
            'tag'   => "blood-{$request->id}",
            'url'   => $notification->responsePageUrl(),
        ];
    }

    /** Donor tapped accept / decline in the email. False when the request is closed or the donor was never invited. */
    public function recordDonorResponse(EmergencyRequest $request, BloodDonor $donor, string $response): bool
    {
        if (! $request->isOpen()) {
            return false;
        }

        return $this->requests->recordResponse($request, $donor->id, $response);
    }

    public function close(EmergencyRequest $request, EmergencyStatus $status): EmergencyRequest
    {
        if (! in_array($request->status, [EmergencyStatus::Open], true)) {
            throw new BloodBankException('This request is already closed.');
        }

        return $this->requests->update($request, ['status' => $status->value, 'closed_at' => now()]);
    }
}
