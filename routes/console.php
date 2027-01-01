<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Release slots held by unpaid online bookings once their payment hold
// lapses (default 5 min; admin/per-service configurable, can be 3-5).
Schedule::call(fn () => \Illuminate\Support\Facades\Cache::put('dscw.scheduler_last_run', now()->toIso8601String(), now()->addDays(7)))->everyMinute();
Schedule::command('bookings:expire-unpaid-payments')
    ->everyMinute()
    ->withoutOverlapping();
