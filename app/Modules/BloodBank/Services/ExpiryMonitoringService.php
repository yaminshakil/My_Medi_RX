<?php

namespace App\Modules\BloodBank\Services;

use App\Models\Hospital;
use App\Modules\BloodBank\Events\BloodStockUpdated;
use App\Modules\BloodBank\Models\BloodBag;
use App\Modules\BloodBank\Notifications\NearExpiryNotification;
use App\Modules\BloodBank\Repositories\Contracts\BloodBagRepositoryInterface;
use App\Modules\BloodBank\Repositories\Contracts\EmergencyRequestRepositoryInterface;
use App\Services\BanglaText;

/** Daily sweep behind `php artisan blood-bank:check-expiry`. */
class ExpiryMonitoringService
{
    public function __construct(
        private readonly BloodBagRepositoryInterface $bags,
        private readonly EmergencyRequestRepositoryInterface $requests,
    ) {}

    /** @return array{expired:int, expiring_soon:int} */
    public function run(): array
    {
        // Expired units leave usable stock immediately; open emergency requests past their window close too.
        $expired = $this->bags->availablePastExpiry()->load('storageUnit:id,hospital_id');
        $expiredCount = $this->bags->markExpired();
        $this->requests->expireStale();

        $soon = $this->bags->expiringSoon(config('blood-bank.expiry_alert_days'), 500);

        $hospitalOf = fn (BloodBag $bag): int => (int) $bag->storageUnit?->hospital_id;
        $expiredByHospital = $expired->groupBy($hospitalOf);
        $soonByHospital = $soon->groupBy($hospitalOf);

        // Each hospital hears about its own units only.
        $hospitals = Hospital::query()
            ->with('owner')
            ->whereKey($expiredByHospital->keys()->merge($soonByHospital->keys())->unique()->all())
            ->get();

        foreach ($hospitals as $hospital) {
            // One line per group + component keeps the digest short enough to read.
            $lines = $soonByHospital->get($hospital->id, collect())
                ->groupBy(fn (BloodBag $bag): string => $bag->blood_group->value.' '.$bag->component->label())
                ->map(fn ($group, string $label): string => sprintf(
                    '%s: %d unit(s), earliest %s',
                    $label,
                    $group->count(),
                    $group->min('expires_at')->format(BanglaText::DATE_TIME)
                ))
                ->values()
                ->all();

            $hospital->owner?->notify(new NearExpiryNotification($lines, $expiredByHospital->get($hospital->id, collect())->count()));
        }

        BloodStockUpdated::fire();

        return ['expired' => $expiredCount, 'expiring_soon' => $soon->count()];
    }
}
