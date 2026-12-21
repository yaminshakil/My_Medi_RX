<?php

namespace App\Console\Commands;

use App\Services\Patients\PatientReminderService;
use Illuminate\Console\Command;

class SendCareReminders extends Command
{
    protected $signature = 'patients:send-care-reminders';

    protected $description = 'Remind patients of medicines running low and vaccinations coming up';

    public function handle(PatientReminderService $reminders): int
    {
        $this->info("Sent {$reminders->sendRefills()} refill and {$reminders->sendVaccinations()} vaccination reminders.");

        return self::SUCCESS;
    }
}
