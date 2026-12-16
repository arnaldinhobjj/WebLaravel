<?php

use App\Http\Controllers\SavedReplyController;
use App\Http\Controllers\SavedTicketViewController;
use App\Http\Controllers\TicketController;
use App\Http\Controllers\TicketDuplicateController;
use App\Http\Controllers\TicketFollowController;
use App\Http\Controllers\TicketLinkController;
use App\Http\Controllers\TicketRequestTypeController;
use App\Http\Controllers\TicketTargetController;
use App\Http\Controllers\TicketTimeEntryController;
use Illuminate\Support\Facades\Route;

Route::prefix('ticket')->name('tickets.')->controller(TicketController::class)->group(function () {
    Route::get('/', 'index')->middleware('can:tickets.view')->name('index');
    Route::get('/export', 'export')->middleware('can:tickets.view')->name('export');
    Route::patch('/bulk', 'bulkUpdate')->middleware('can:tickets.view')->name('bulk');
    Route::post('/{ticket}/duplicate', [TicketDuplicateController::class, 'store'])->whereNumber('ticket')->middleware('can:tickets.edit')->name('duplicate');
    Route::delete('/{ticket}/duplicate', [TicketDuplicateController::class, 'destroy'])->whereNumber('ticket')->middleware('can:tickets.edit')->name('duplicate.destroy');
    Route::post('/{ticket}/links', [TicketLinkController::class, 'store'])->whereNumber('ticket')->middleware('can:tickets.edit')->name('links.store');
    Route::delete('/{ticket}/links/{related}', [TicketLinkController::class, 'destroy'])->whereNumber(['ticket', 'related'])->middleware('can:tickets.edit')->name('links.destroy');
    Route::post('/{ticket}/rating', 'rate')->whereNumber('ticket')->middleware('can:tickets.view')->name('rate');
    Route::patch('/{ticket}/comments/{activity}', 'editComment')->whereNumber(['ticket', 'activity'])->middleware('can:tickets.reply')->name('comment.update');
    Route::post('/{ticket}/time', [TicketTimeEntryController::class, 'store'])->whereNumber('ticket')->middleware('can:tickets.edit')->name('time.store');
    Route::delete('/{ticket}/time/{entry}', [TicketTimeEntryController::class, 'destroy'])->whereNumber(['ticket', 'entry'])->middleware('can:tickets.edit')->name('time.destroy');
    Route::post('/{ticket}/follow', [TicketFollowController::class, 'store'])->whereNumber('ticket')->middleware('can:tickets.view')->name('follow');
    Route::delete('/{ticket}/follow', [TicketFollowController::class, 'destroy'])->whereNumber('ticket')->middleware('can:tickets.view')->name('unfollow');
    Route::prefix('replies')->name('replies.')->middleware('can:tickets.reply')->controller(SavedReplyController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::put('/{reply}', 'update')->whereNumber('reply')->name('update');
        Route::delete('/{reply}', 'destroy')->whereNumber('reply')->name('destroy');
    });
    Route::post('/views', [SavedTicketViewController::class, 'store'])->middleware('can:tickets.view')->name('views.store');
    Route::delete('/views/{view}', [SavedTicketViewController::class, 'destroy'])->whereNumber('view')->middleware('can:tickets.view')->name('views.destroy');
    Route::prefix('catalogue')->name('catalogue.')->middleware('can:tickets.catalogue')->controller(TicketRequestTypeController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('/{requestType}', 'edit')->whereNumber('requestType')->name('edit');
        Route::put('/{requestType}', 'update')->whereNumber('requestType')->name('update');
    });
    Route::get('/targets', [TicketTargetController::class, 'edit'])->middleware('can:tickets.view')->name('targets.edit');
    Route::put('/targets', [TicketTargetController::class, 'update'])->middleware('can:tickets.targets')->name('targets.update');
    Route::put('/targets/assignment', [TicketTargetController::class, 'updateAssignment'])->middleware('can:tickets.targets')->name('targets.assignment');
    Route::get('/create', 'create')->middleware('can:tickets.create')->name('create');
    Route::post('/', 'store')->middleware('can:tickets.create')->name('store');
    Route::get('/{ticket}', 'show')->whereNumber('ticket')->middleware('can:tickets.view')->name('show');
    Route::patch('/{ticket}', 'update')->whereNumber('ticket')->middleware('can:tickets.view')->name('update');
    Route::post('/{ticket}/comments', 'comment')->whereNumber('ticket')->middleware('can:tickets.reply')->name('comment');
});
