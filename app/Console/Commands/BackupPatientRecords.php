<?php

namespace App\Console\Commands;

use App\Models\Patient;
use App\Services\Patients\PatientBackupService;
use Illuminate\Console\Command;

class BackupPatientRecords extends Command
{
    protected $signature = 'patients:backup';

    protected $description = 'Save an encrypted backup for every patient whose records changed';

    public function handle(PatientBackupService $backups): int
    {
        $saved = 0;

        Patient::query()->whereNotNull('user_id')->chunkById(100, function ($patients) use ($backups, &$saved): void {
            foreach ($patients as $patient) {
                $saved += (int) ($backups->create($patient, automatic: true) !== null);
            }
        });

        $this->info("{$saved} backup(s) saved.");

        return self::SUCCESS;
    }
}
