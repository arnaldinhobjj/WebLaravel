<?php

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Middleware\AuthenticateApiToken;
use Illuminate\Support\Facades\Route;

// The read-only API for people's own scripts and tools, with a personal
// access token (Settings → API tokens). Version 1 lives under /api/v1.
Route::prefix('v1')->name('api.v1.')->middleware([AuthenticateApiToken::class, 'throttle:api-token'])->controller(ApiController::class)->group(function () {
    Route::get('/me', 'me')->name('me');
    Route::get('/tickets', 'tickets')->name('tickets');
    Route::get('/tickets/{ticket}', 'ticket')->whereNumber('ticket')->name('tickets.show');
    Route::get('/incidents', 'incidents')->name('incidents');
    Route::get('/incidents/{incident}', 'incident')->whereNumber('incident')->name('incidents.show');
    Route::get('/equipment', 'equipment')->name('equipment');
    Route::get('/people', 'people')->name('people');
});
