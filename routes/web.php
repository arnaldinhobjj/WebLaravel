<?php

use App\Http\Controllers\CalendarFeedController;
use App\Http\Controllers\IncidentReportPointController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\LoginController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\RoomDisplayController;
use App\Http\Controllers\SocialLoginController;
use App\Http\Controllers\TwoFactorChallengeController;
use App\Http\Controllers\VisitorKioskController;
use App\Http\Controllers\VisitorPassController;
use App\Http\Middleware\ConvertCsvExport;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\SetLocale;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store']);
    Route::get('/login/{provider}/redirect', [SocialLoginController::class, 'redirect'])->whereIn('provider', array_keys(SocialLoginController::PROVIDERS))->middleware('throttle:30,1')->name('login.social');
    Route::get('/login/{provider}/callback', [SocialLoginController::class, 'callback'])->whereIn('provider', array_keys(SocialLoginController::PROVIDERS))->middleware('throttle:30,1')->name('login.social.callback');
    Route::get('/forgot-password', [PasswordResetController::class, 'create'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'store'])->middleware('throttle:6,1')->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'edit'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'update'])->middleware('throttle:10,1')->name('password.update');
    Route::get('/invite/{token}', [InvitationController::class, 'edit'])->name('invite.accept');
    Route::post('/invite', [InvitationController::class, 'update'])->middleware('throttle:10,1')->name('invite.update');
    Route::get('/two-factor-challenge', [TwoFactorChallengeController::class, 'create'])->name('two-factor.challenge');
    Route::post('/two-factor-challenge', [TwoFactorChallengeController::class, 'store'])->middleware('throttle:30,1');
});

// A person's private calendar subscription: the secret link is the key, so no sign-in.
Route::get('/calendar/feed/{token}.ics', [CalendarFeedController::class, 'show'])->where('token', '[A-Za-z0-9]{48}')->middleware('throttle:60,1')->name('calendar.feed');

// The reception tablet: visitors sign themselves in and out. The secret link is the key, so no sign-in.
Route::prefix('kiosk/{token}')->where(['token' => '[A-Za-z0-9]{48}'])->middleware('throttle:60,1')->name('kiosk.')->controller(VisitorKioskController::class)->group(function () {
    Route::get('/', 'show')->name('show');
    Route::post('/sign-in', 'signIn')->middleware('throttle:20,1')->name('sign-in');
    Route::post('/pass', 'signInWithPass')->middleware('throttle:20,1')->name('pass');
    Route::post('/sign-out', 'signOut')->middleware('throttle:20,1')->name('sign-out');
});

// The screen outside a meeting room. The secret link is the key, so no sign-in; it reloads every minute.
Route::get('/room-display/{token}', [RoomDisplayController::class, 'show'])->where('token', '[A-Za-z0-9]{48}')->middleware('throttle:120,1')->name('rooms.display');

// QR posters: report a near miss or hazard without signing in. The secret link is the key.
Route::get('/report/{token}', [IncidentReportPointController::class, 'form'])->where('token', '[A-Za-z0-9]{32}')->middleware('throttle:30,1')->name('report.show');
Route::post('/report/{token}', [IncidentReportPointController::class, 'submit'])->where('token', '[A-Za-z0-9]{32}')->middleware('throttle:5,1')->name('report.submit');

// A visitor's pass from their invite email. The code in the link is the key, so no sign-in.
Route::get('/visit/{code}', [VisitorPassController::class, 'show'])->where('code', '[A-Za-z0-9]{10}')->middleware('throttle:30,1')->name('visitor-pass.show');

// Signed-in pages, one file per area in routes/web/. They load in this order,
// which route matching depends on: settings.php ends with the /{username}
// catch-all, so it must stay last. auth.session signs a person out everywhere
// else when their password changes; deactivated accounts are signed out too.
// Any CSV download among them can also come as Excel or PDF (?format=xlsx|pdf).
Route::middleware(['auth', 'auth.session', EnsureAccountIsActive::class, SetLocale::class, ConvertCsvExport::class])->group(function () {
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
