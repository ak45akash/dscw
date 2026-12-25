<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Release slots held by unpaid online bookings once their payment hold
// (15–30 min, see BOOKING_PAYMENT_HOLD_MINUTES) lapses.
Schedule::command('bookings:expire-unpaid-payments')
    ->everyFiveMinutes()
    ->withoutOverlapping();
