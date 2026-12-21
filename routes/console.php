<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Custom domains waiting for DNS or a certificate.
Schedule::command('m3een:domains-check')->everyFiveMinutes()->withoutOverlapping();

// Monthly memberships ending within three days.
Schedule::command('m3een:membership-reminders')->dailyAt('09:00')->withoutOverlapping();

// Weekly at-risk students digest (owners, teachers, parents if enabled).
Schedule::command('m3een:at-risk-digest')->weeklyOn(0, '08:00')->withoutOverlapping();

// Weekly AI summary for parents (academies that turned it on), Thursday evening.
Schedule::command('m3een:parent-summaries')->weeklyOn(4, '18:00')->withoutOverlapping();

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

// Housekeeping (phase 9): expired reset tokens and failed jobs older than
// 30 days. Not sanctum:prune-expired: API tokens are an academy table under
// row-level security, so an unscoped prune would silently delete nothing.
Schedule::command('auth:clear-resets')->daily();
Schedule::command('queue:prune-failed --hours=720')->daily();

// Monitoring (phase 9): a dead-man's switch. Every five minutes the
// scheduler calls the heartbeat address (Healthchecks.io, Better Stack or
// similar), which alerts when the calls stop: the scheduler, the database
// or the server is down. Off when M3EEN_HEARTBEAT_URL is empty.
if (is_string($heartbeat = config('monitoring.heartbeat_url')) && $heartbeat !== '') {
    Schedule::call(fn () => DB::select('SELECT 1'))->name('heartbeat')->everyFiveMinutes()->pingOnSuccess($heartbeat);
}
