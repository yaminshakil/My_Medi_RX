<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use Illuminate\Console\Command;

class PruneAuditLogs extends Command
{
    protected $signature = 'audit-logs:prune';

    protected $description = 'Remove central log entries older than a year';

    public function handle(): int
    {
        $removed = AuditLog::query()->where('created_at', '<', now()->subDays(AuditLog::DAYS_TO_KEEP))->delete();
        $this->info("{$removed} entries removed.");

        return self::SUCCESS;
    }
}
