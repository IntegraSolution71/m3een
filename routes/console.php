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

// Payments: retry failed webhooks, check pending orders with the gateway,
// expire old ones; once a day also re-check recently paid orders.
Schedule::command('m3een:payments-reconcile')->everyTenMinutes()->withoutOverlapping();
Schedule::command('m3een:payments-reconcile --verify-paid')->dailyAt('03:30')->withoutOverlapping();

// M3een subscriptions: trial ends, renewal invoices, grace periods,
// read-only and suspension, and invoices waiting on Bedaya's gateway.
Schedule::command('m3een:billing-run')->hourly()->withoutOverlapping();

// SMS held for quiet hours; outgoing webhooks waiting for another try.
Schedule::command('m3een:messages-release')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('m3een:webhooks-retry')->everyMinute()->withoutOverlapping();
