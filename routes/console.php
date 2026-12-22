<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('subscriptions:expire')->everyMinute();
Schedule::command('medications:send-dose-reminders')->everyMinute()->withoutOverlapping(10);
Schedule::command('medications:generate-doses')->hourly()->withoutOverlapping(30);
Schedule::command('patients:backup')->weeklyOn(5, '03:00')->withoutOverlapping(120);
Schedule::command('patients:send-care-reminders')->dailyAt('09:00')->withoutOverlapping(30);
Schedule::command('pharmacies:send-stock-alerts')->dailyAt('08:00')->withoutOverlapping(30);
