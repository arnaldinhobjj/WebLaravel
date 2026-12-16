<?php

use App\Http\Controllers\ActionRunController;
use App\Http\Controllers\ConfirmPasswordController;
use App\Http\Controllers\EmergencyContactController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\LoginController;
use App\Http\Controllers\SharedActionController;
use App\Http\Controllers\TourController;
use Illuminate\Support\Facades\Route;

Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

Route::get('/', [HomeController::class, 'index'])->name('dashboard');

Route::get('/confirm-password', [ConfirmPasswordController::class, 'create'])->name('password.confirm');
Route::post('/confirm-password', [ConfirmPasswordController::class, 'store'])->middleware('throttle:10,1');

// The first-run tour was finished or skipped.
Route::post('/tour/complete', TourController::class)->name('tour.complete');

Route::post('/favorites/{module}', [HomeController::class, 'toggleFavorite'])->name('favorites.toggle');
// Shared actions (actions/*.yml in the project): view and edit the YAML, run.
Route::get('/actions/shared/{slug}', [SharedActionController::class, 'edit'])->middleware('can:shared_actions.view')->name('actions.shared.show');
Route::put('/actions/shared/{slug}', [SharedActionController::class, 'update'])->middleware('can:shared_actions.edit')->name('actions.shared.update');
Route::prefix('actions/shared/{slug}')->name('actions.shared.')->middleware('can:shared_actions.run')->controller(ActionRunController::class)->group(function () {
    Route::get('/run', 'createShared')->name('run.form');
    Route::post('/run', 'storeShared')->name('run');
});
Route::post('/mentions/{ticket}/resolve', [HomeController::class, 'resolveMention'])->whereNumber('ticket')->name('mentions.resolve');
Route::post('/mentions/{ticket}/dismiss', [HomeController::class, 'dismissMention'])->whereNumber('ticket')->name('mentions.dismiss');
Route::post('/mentions/restore', [HomeController::class, 'restoreMentions'])->name('mentions.restore');

Route::post('/settings/reset-home', [HomeController::class, 'resetHome'])->name('settings.reset-home');

// Your own emergency contacts; others see them on your directory page.
Route::get('/emergency-contacts', [EmergencyContactController::class, 'edit'])->name('emergency-contacts.edit');
Route::put('/emergency-contacts', [EmergencyContactController::class, 'update'])->name('emergency-contacts.update');
