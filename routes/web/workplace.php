<?php

use App\Http\Controllers\AnnouncementController;
use App\Http\Controllers\BuildingController;
use App\Http\Controllers\DirectoryController;
use App\Http\Controllers\HandoverController;
use App\Http\Controllers\LeaveController;
use App\Http\Controllers\MaintenanceController;
use App\Http\Controllers\ReturnToWorkController;
use App\Http\Controllers\ShiftController;
use App\Http\Controllers\ShiftSwapController;
use App\Http\Controllers\WorkOrderController;
use Illuminate\Support\Facades\Route;

// People directory: everyone's job title, department and contact details.
Route::prefix('directory')->name('directory.')->middleware('can:directory.view')->group(function () {
    Route::get('/', [DirectoryController::class, 'index'])->name('index');
    Route::get('/org-chart', [DirectoryController::class, 'orgChart'])->name('org-chart');
    Route::get('/{person:username}', [DirectoryController::class, 'show'])->name('show');
});

// Shift handover: notes for the next shift and open follow-ups.
Route::prefix('handover')->name('handover.')->middleware('can:handover.view')->controller(HandoverController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->middleware('can:handover.create')->name('store');
    Route::post('/{note}/read', 'acknowledge')->whereNumber('note')->middleware('can:handover.create')->name('acknowledge');
    Route::post('/{note}/resolve', 'resolve')->whereNumber('note')->middleware('can:handover.create')->name('resolve');
});

// Staff rota, a week at a time.
Route::prefix('shifts')->name('shifts.')->middleware('can:shifts.view')->group(function () {
    Route::get('/', [ShiftController::class, 'index'])->name('index');
    Route::post('/', [ShiftController::class, 'store'])->middleware('can:shifts.create')->name('store');
    Route::post('/copy-previous-week', [ShiftController::class, 'copyPreviousWeek'])->middleware('can:shifts.create')->name('copy');
    Route::get('/{shift}/edit', [ShiftController::class, 'edit'])->whereNumber('shift')->middleware('can:shifts.edit')->name('edit');
    Route::put('/{shift}', [ShiftController::class, 'update'])->whereNumber('shift')->middleware('can:shifts.edit')->name('update');
    Route::delete('/{shift}', [ShiftController::class, 'destroy'])->whereNumber('shift')->middleware('can:shifts.delete')->name('destroy');
});

// Shift swaps: offer a shift, a colleague takes it, a rota planner approves.
Route::prefix('shift-swaps')->name('shift-swaps.')->middleware('can:shifts.view')->controller(ShiftSwapController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->name('store');
    Route::post('/{swap}/take', 'take')->whereNumber('swap')->name('take');
    Route::post('/{swap}/decision', 'decide')->whereNumber('swap')->middleware('can:shifts.edit')->name('decide');
    Route::post('/{swap}/cancel', 'cancel')->whereNumber('swap')->name('cancel');
});

// Maintenance: recurring tasks, marking them done, planning them.
Route::prefix('maintenance')->name('maintenance.')->middleware('can:maintenance.view')->controller(MaintenanceController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/create', 'create')->middleware('can:maintenance.create')->name('create');
    Route::post('/', 'store')->middleware('can:maintenance.create')->name('store');
    Route::prefix('{task}')->whereNumber('task')->group(function () {
        Route::get('/', 'show')->name('show');
        Route::get('/edit', 'edit')->middleware('can:maintenance.edit')->name('edit');
        Route::put('/', 'update')->middleware('can:maintenance.edit')->name('update');
        Route::delete('/', 'destroy')->middleware('can:maintenance.delete')->name('destroy');
        Route::post('/done', 'markDone')->name('done');
    });
});

// Buildings: the sites, who looks after them and what is going on in each.
Route::prefix('buildings')->name('buildings.')->middleware('can:buildings.view')->controller(BuildingController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/create', 'create')->middleware('can:buildings.create')->name('create');
    Route::post('/', 'store')->middleware('can:buildings.create')->name('store');
    Route::prefix('{building}')->whereNumber('building')->group(function () {
        Route::get('/', 'show')->name('show');
        Route::get('/edit', 'edit')->middleware('can:buildings.edit')->name('edit');
        Route::put('/', 'update')->middleware('can:buildings.edit')->name('update');
        Route::delete('/', 'destroy')->middleware('can:buildings.delete')->name('destroy');
    });
});

// Work orders: one-off jobs with a checklist; assignees work through them.
Route::prefix('work-orders')->name('work-orders.')->middleware('can:work_orders.view')->controller(WorkOrderController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/create', 'create')->middleware('can:work_orders.create')->name('create');
    Route::post('/', 'store')->middleware('can:work_orders.create')->name('store');
    Route::prefix('{order}')->whereNumber('order')->group(function () {
        Route::get('/', 'show')->name('show');
        Route::get('/edit', 'edit')->middleware('can:work_orders.edit')->name('edit');
        Route::put('/', 'update')->middleware('can:work_orders.edit')->name('update');
        Route::delete('/', 'destroy')->middleware('can:work_orders.delete')->name('destroy');
        Route::patch('/status', 'updateStatus')->name('status');
        Route::post('/items', 'storeItem')->name('items.store');
        Route::patch('/items/{item}', 'toggleItem')->whereNumber('item')->name('items.toggle');
        Route::post('/notes', 'storeNote')->name('notes.store');
        Route::post('/parts', 'takeParts')->name('parts.take');
        Route::post('/parts/return', 'returnParts')->name('parts.return');
    });
});

// Equipment: the register of what Fort Vale owns, with its repairs and maintenance.
Route::prefix('leave')->name('leave.')->middleware('can:leave.view')->controller(LeaveController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/create', 'create')->name('create');
    Route::get('/balances', 'balances')->middleware('can:leave.approve')->name('balances');
    Route::get('/balances/export', 'exportBalances')->middleware('can:leave.approve')->name('balances.export');
    Route::post('/', 'store')->name('store');
    Route::post('/{leave}/decide', 'decide')->whereNumber('leave')->name('decide');
    Route::post('/{leave}/cancel', 'cancel')->whereNumber('leave')->name('cancel');
});

// Return to work: interviews after sick leave, by whoever approves leave.
Route::prefix('return-to-work')->name('return-to-work.')->middleware('can:leave.approve')->controller(ReturnToWorkController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/{leave}', 'store')->whereNumber('leave')->name('store');
});

Route::prefix('announcements')->name('announcements.')->middleware('can:announcements.view')->controller(AnnouncementController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/create', 'create')->middleware('can:announcements.create')->name('create');
    Route::post('/', 'store')->middleware('can:announcements.create')->name('store');
    Route::prefix('{announcement}')->whereNumber('announcement')->group(function () {
        Route::get('/', 'show')->name('show');
        Route::post('/read', 'read')->name('read');
        Route::get('/edit', 'edit')->name('edit');
        Route::put('/', 'update')->name('update');
        Route::delete('/', 'destroy')->middleware('can:announcements.delete')->name('destroy');
    });
});
