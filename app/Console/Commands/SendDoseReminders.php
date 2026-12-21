<?php

namespace App\Console\Commands;

use App\Models\MedicationLog;
use App\Services\Patients\PatientReminderService;
use Illuminate\Console\Command;

class SendDoseReminders extends Command
{
    protected $signature = 'medications:send-dose-reminders';

    protected $description = 'Remind patients of doses that are due and mark unanswered ones as missed';

    public function handle(PatientReminderService $reminders): int
    {
        MedicationLog::query()->overdue()->update(['status' => 'missed']);

        $this->info("Sent {$reminders->sendDueDoses()} dose reminders.");

        return self::SUCCESS;
    }
}
