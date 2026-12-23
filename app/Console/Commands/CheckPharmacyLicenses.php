<?php

namespace App\Console\Commands;

use App\Models\PharmacyLicense;
use App\Services\Pharmacy\PharmacyService;
use Illuminate\Console\Command;

class CheckPharmacyLicenses extends Command
{
    protected $signature = 'pharmacies:check-licenses';

    protected $description = 'Warn pharmacies before a licence expires, and mark the ones that did';

    public function handle(PharmacyService $pharmacies): int
    {
        // One pharmacy's problem must not stop the others.
        PharmacyLicense::query()->verified()->with('pharmacy.owner')
            ->whereDate('expiry_date', '<=', today()->addDays(PharmacyService::LICENSE_WARNING_DAYS)->toDateString())
            ->lazyById(100, 'id')
            ->each(fn (PharmacyLicense $license) => rescue(fn () => $pharmacies->checkExpiry($license)));

        return self::SUCCESS;
    }
}
