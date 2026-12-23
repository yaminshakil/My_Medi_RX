<?php

use App\Http\Controllers\Admin\AuditLogController;
use App\Models\User;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('subscriptions:expire')->everyMinute();
Schedule::command('medications:send-dose-reminders')->everyMinute()->withoutOverlapping(10);
Schedule::command('medications:generate-doses')->hourly()->withoutOverlapping(30);
Schedule::command('patients:backup')->weeklyOn(5, '03:00')->withoutOverlapping(120);
Schedule::command('patients:send-care-reminders')->dailyAt('09:00')->withoutOverlapping(30);
Schedule::command('pharmacies:check-licenses')->dailyAt('07:45')->withoutOverlapping(30);
Schedule::command('pharmacies:send-stock-alerts')->dailyAt('08:00')->withoutOverlapping(30);
Schedule::command('announcements:send')->everyMinute()->withoutOverlapping(10);
Schedule::command('prescriptions:scan')->hourly()->withoutOverlapping(30);
Schedule::command('audit-logs:prune')->dailyAt('02:30');
Schedule::call(fn () => User::query()->where('status', 'suspended')->where('suspended_until', '<=', now())->each(fn (User $user) => $user->reopenAfterSuspension()))
    ->everyFiveMinutes()->name('reopen-suspended-accounts')->withoutOverlapping(10);
// The system log page shows whether scheduled tasks run at all.
Schedule::call(fn () => Cache::forever(AuditLogController::SCHEDULE_KEY, now()->toIso8601String()))->everyMinute()->name('schedule-heartbeat');
