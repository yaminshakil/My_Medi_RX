<?php

namespace App\Console\Commands;

use App\Services\Admin\AnnouncementDelivery;
use Illuminate\Console\Command;

class SendDueAnnouncements extends Command
{
    protected $signature = 'announcements:send';

    protected $description = 'Send the announcements whose time has come';

    public function handle(AnnouncementDelivery $delivery): int
    {
        $this->info("Sent to {$delivery->sendDue()} people.");

        return self::SUCCESS;
    }
}
