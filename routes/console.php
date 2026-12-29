<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Backup for the delayed search jobs, and for live updates that Firebase missed.
Schedule::command('zahab:expire-offers')->everyMinute()->withoutOverlapping(5);
Schedule::command('zahab:publish-pending')->everyMinute()->withoutOverlapping(5);
Schedule::command('zahab:send-scheduled-campaigns')->everyMinute();
