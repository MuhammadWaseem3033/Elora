
<?php

use Illuminate\Support\Facades\Schedule;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Automatic Pinterest token refresh.
Schedule::command('social:pinterest-refresh-tokens')
    ->hourly()
    ->withoutOverlapping(10);

// Detect newly published website content.
Schedule::command('social:pinterest-detect')
    ->everyFiveMinutes()
    ->withoutOverlapping(15)
    ->when(fn() => config(
        'social.pinterest.automatic_scheduling',
        false
    ));

// Recover stuck Pinterest publishing jobs.
Schedule::command('social:pinterest-recover')
    ->everyFiveMinutes()
    ->withoutOverlapping(10);

// Automatic Pinterest publishing dispatch.
Schedule::command('social:pinterest-dispatch')
    ->everyMinute()
    ->withoutOverlapping(5)
    ->when(fn() => config(
        'social.pinterest.publishing_enabled',
        false
    ));
