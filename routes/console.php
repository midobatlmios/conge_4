<?php

use App\Support\CompanyHost;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
 * Scheduled tasks. On the server, the Laravel scheduler must run every minute:
 *   * * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1
 * (on a development machine: `php artisan schedule:work`).
 */

// Morning reminders on weekdays (public holidays are skipped by the command itself).
Schedule::command('reminders:send')
    ->weekdays()
    ->at(config('conge.reminders.send_at'))
    ->timezone(config('conge.reminders.timezone'))
    ->withoutOverlapping()
    ->onOneServer();

// The companies' invoices (8.33): monthly ones on the 1st, yearly ones on their anniversary.
// Every day, so a yearly anniversary or a missed day is never skipped; nothing is invoiced twice.
Schedule::command('invoices:generate')
    ->skip(fn () => CompanyHost::onPremise())
    ->dailyAt('05:00')
    ->timezone(config('conge.reminders.timezone'))
    ->withoutOverlapping()
    ->onOneServer();

// Closed accounts (8.36): their data is deleted once their time is up.
Schedule::command('companies:delete-closed')
    ->dailyAt('03:00')
    ->timezone(config('conge.reminders.timezone'))
    ->withoutOverlapping()
    ->onOneServer();

// The public demo (9.5): rebuilt every night, so its data stays dated around today.
Schedule::command('demo:refresh')
    ->skip(fn () => CompanyHost::onPremise())
    ->dailyAt('02:30')
    ->timezone(config('conge.reminders.timezone'))
    ->withoutOverlapping()
    ->onOneServer();

// Departures (7.1c): the night after the last day, the account is deactivated and the contract ended.
Schedule::command('departures:close')
    ->dailyAt('01:00')
    ->timezone(config('conge.reminders.timezone'))
    ->withoutOverlapping()
    ->onOneServer();

// Excel imports (T10): files never confirmed, and rejected rows kept for correction, hold personal data.
Schedule::command('imports:prune')
    ->dailyAt('01:30')
    ->timezone(config('conge.reminders.timezone'))
    ->withoutOverlapping()
    ->onOneServer();

// The access logs (T3): a log changed outside the app is reported (Sentry).
// After the demo's rebuild and the closed accounts' deletion.
Schedule::command('audit:verify')
    ->dailyAt('04:00')
    ->timezone(config('conge.reminders.timezone'))
    ->withoutOverlapping()
    ->onOneServer();
