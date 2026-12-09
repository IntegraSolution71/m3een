<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Custom domains waiting for DNS or a certificate.
Schedule::command('m3een:domains-check')->everyFiveMinutes()->withoutOverlapping();

// Live sessions starting within the hour.
Schedule::command('m3een:live-reminders')->everyFiveMinutes()->withoutOverlapping();
