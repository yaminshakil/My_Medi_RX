<?php

namespace App\Console\Commands;

use App\Models\Pharmacy;
use App\Services\Pharmacy\PharmacyStockAlertService;
use Illuminate\Console\Command;

class SendPharmacyStockAlerts extends Command
{
    protected $signature = 'pharmacies:send-stock-alerts';

    protected $description = 'Tell pharmacies about medicines that run low or are about to expire';

    public function handle(PharmacyStockAlertService $alerts): int
    {
        // One pharmacy's problem must not stop the others.
        Pharmacy::query()->approved()->lazyById(100, 'id')
            ->each(fn (Pharmacy $pharmacy) => rescue(fn () => $alerts->check($pharmacy->id)));

        return self::SUCCESS;
    }
}
