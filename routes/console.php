<?php

use App\Models\ActionRun;
use App\Models\AiTokenCall;
use App\Models\BellNotification;
use App\Models\DeletedRecord;
use App\Models\SentReminder;
use App\Services\Workflows\WorkflowScheduler;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Actions with `on: schedule` (cron). Needs `php artisan schedule:work` running.
Schedule::call(fn () => app(WorkflowScheduler::class)->runDue(now()))
    ->everyMinute()
    ->name('fortvale-scheduled-actions')
    ->withoutOverlapping();

// Files that have been in the trash for 30 days are deleted for good.
Schedule::command('files:empty-trash')->daily()->name('fortvale-empty-file-trash');

// Leavers' accounts are turned off the day after their leaving date.
Schedule::command('people:deactivate-leavers')->dailyAt('00:30')->name('fortvale-deactivate-leavers')->withoutOverlapping();

// Contract notice dates and warranties that are coming up go in the bell.
Schedule::command('reminders:send')->dailyAt('07:00')->name('fortvale-due-date-reminders')->withoutOverlapping();

// Bell summaries by email, after the morning reminders.
Schedule::command('notifications:digest')->dailyAt('07:30')->name('fortvale-notification-digests')->withoutOverlapping();

// Fridges should be read by late morning; chase the ones that weren't.
Schedule::command('reminders:send --fridges')->dailyAt('11:00')->name('fortvale-fridge-reminders')->withoutOverlapping();

// Tickets close to or past their response targets.
Schedule::command('reminders:send --ticket-targets')->everyFifteenMinutes()->name('fortvale-ticket-target-reminders')->withoutOverlapping();

// Lone workers who miss a check-in can't wait for the morning run.
Schedule::command('reminders:send --lone-working')->everyFiveMinutes()->name('fortvale-lone-working-reminders')->withoutOverlapping();

// Desks nobody checked in to by the release time are freed (only if a release time is set).
Schedule::command('desks:release-no-shows')->everyFifteenMinutes()->weekdays()->between('09:00', '13:00')->name('fortvale-release-no-show-desks')->withoutOverlapping();

// Reports people asked to be emailed as a PDF, on Mondays and the 1st of the month.
Schedule::command('reports:send-scheduled')->dailyAt('06:45')->name('fortvale-scheduled-reports')->withoutOverlapping();

// Webhook posts that didn't get through are tried again, a little later each time.
Schedule::command('webhooks:retry')->everyMinute()->name('fortvale-webhook-retries')->withoutOverlapping(60)->runInBackground();

// Closes tickets left resolved for TICKETS_AUTO_CLOSE_DAYS, and reopens waiting tickets whose date has come.
Schedule::command('tickets:housekeeping')->dailyAt('06:30')->name('fortvale-ticket-housekeeping')->withoutOverlapping();

// Old bell notifications, reminder notes, AI call records and action run history.
Schedule::command('model:prune', ['--model' => [BellNotification::class, SentReminder::class, AiTokenCall::class, ActionRun::class, DeletedRecord::class]])
    ->dailyAt('03:00')->name('fortvale-prune-old-records')->withoutOverlapping();
