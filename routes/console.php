<?php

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

// Contract notice dates and warranties that are coming up go in the bell.
Schedule::command('reminders:send')->dailyAt('07:00')->name('fortvale-due-date-reminders')->withoutOverlapping();

// Fridges should be read by late morning; chase the ones that weren't.
Schedule::command('reminders:send --fridges')->dailyAt('11:00')->name('fortvale-fridge-reminders')->withoutOverlapping();

// Lone workers who miss a check-in can't wait for the morning run.
Schedule::command('reminders:send --lone-working')->everyFiveMinutes()->name('fortvale-lone-working-reminders')->withoutOverlapping();
