<?php

use App\Http\Controllers\CalendarController;
use App\Http\Controllers\CalendarFeedController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\VisitorController;
use App\Http\Controllers\VisitorKioskController;
use Illuminate\Support\Facades\Route;

// Calendar: due tickets, expected visitors and your shifts, a month at a time.
Route::get('/calendar', [CalendarController::class, 'index'])->name('calendar.index');
Route::post('/calendar/feed', [CalendarFeedController::class, 'reset'])->name('calendar.feed.reset');
Route::delete('/calendar/feed', [CalendarFeedController::class, 'destroy'])->name('calendar.feed.destroy');

// The bell: reminders sent to you.
Route::prefix('notifications')->name('notifications.')->controller(NotificationController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/read', 'readAll')->name('read-all');
    Route::get('/{notification}', 'open')->whereUuid('notification')->name('open');
});

// Visitor log: expected visitors, who is on site, signing in and out.
Route::prefix('visitors')->name('visitors.')->middleware('can:visitors.view')->group(function () {
    Route::get('/', [VisitorController::class, 'index'])->name('index');
    Route::post('/', [VisitorController::class, 'store'])->middleware('can:visitors.create')->name('store');
    Route::post('/kiosk', [VisitorKioskController::class, 'setUp'])->middleware('can:visitors.edit')->name('kiosk.set-up');
    Route::delete('/kiosk', [VisitorKioskController::class, 'turnOff'])->middleware('can:visitors.edit')->name('kiosk.turn-off');
    Route::put('/kiosk/agreement', [VisitorKioskController::class, 'saveAgreement'])->middleware('can:visitors.edit')->name('kiosk.agreement');
    Route::get('/export', [VisitorController::class, 'export'])->name('export');
    Route::prefix('{visitor}')->whereNumber('visitor')->group(function () {
        Route::get('/edit', [VisitorController::class, 'edit'])->middleware('can:visitors.edit')->name('edit');
        Route::put('/', [VisitorController::class, 'update'])->middleware('can:visitors.edit')->name('update');
        Route::post('/invite', [VisitorController::class, 'invite'])->middleware('can:visitors.edit')->name('invite');
        Route::post('/sign-in', [VisitorController::class, 'signIn'])->middleware('can:visitors.edit')->name('sign-in');
        Route::post('/sign-out', [VisitorController::class, 'signOut'])->middleware('can:visitors.edit')->name('sign-out');
        Route::delete('/', [VisitorController::class, 'destroy'])->middleware('can:visitors.delete')->name('destroy');
    });
});
