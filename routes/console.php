<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Offline edition: a daily backup (does nothing unless BACKUP_DAILY is on).
Schedule::command('backup:run')->hourly();

// Original photos go to the owner's Google Drive (does nothing until it is connected).
Schedule::command('photos:backup')->everyFiveMinutes()->withoutOverlapping(15);

// A locked copy of the database goes there too, once the owner has set its password.
Schedule::command('backup:drive')->dailyAt('01:00')->withoutOverlapping(60);
