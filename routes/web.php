<?php

use App\Http\Controllers\CalendarFeedController;
use App\Http\Controllers\LoginController;
use App\Http\Middleware\EnsureAccountIsActive;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store']);
});

// A person's private calendar subscription: the secret link is the key, so no sign-in.
Route::get('/calendar/feed/{token}.ics', [CalendarFeedController::class, 'show'])->where('token', '[A-Za-z0-9]{48}')->middleware('throttle:60,1')->name('calendar.feed');

// Signed-in pages, one file per area in routes/web/. They load in this order,
// which route matching depends on: settings.php ends with the /{username}
// catch-all, so it must stay last. auth.session signs a person out everywhere
// else when their password changes; deactivated accounts are signed out too.
Route::middleware(['auth', 'auth.session', EnsureAccountIsActive::class])->group(function () {
    require __DIR__.'/web/home.php';
    require __DIR__.'/web/tickets.php';
    require __DIR__.'/web/email.php';
    require __DIR__.'/web/ai.php';
    require __DIR__.'/web/files.php';
    require __DIR__.'/web/workplace.php';
    require __DIR__.'/web/site-safety.php';
    require __DIR__.'/web/site-operations.php';
    require __DIR__.'/web/governance.php';
    require __DIR__.'/web/approvals-and-reports.php';
    require __DIR__.'/web/purchasing.php';
    require __DIR__.'/web/health-and-safety.php';
    require __DIR__.'/web/people.php';
    require __DIR__.'/web/calendar-and-visitors.php';
    require __DIR__.'/web/settings.php';
});
