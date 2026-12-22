<?php

namespace App\Console\Commands;

use App\Services\Admin\PrescriptionMonitor;
use Illuminate\Console\Command;

class ScanPrescriptions extends Command
{
    protected $signature = 'prescriptions:scan';

    protected $description = 'Flag recent prescriptions that a person should look at';

    public function handle(PrescriptionMonitor $monitor): int
    {
        $this->info("{$monitor->scan()} new flags.");

        return self::SUCCESS;
    }
}
