<?php

use App\Http\Controllers\AccountStatusController;
use App\Http\Controllers\ActionController;
use App\Http\Controllers\ActionRunController;
use App\Http\Controllers\ApiTokenController;
use App\Http\Controllers\CustomFieldController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DashboardCopyController;
use App\Http\Controllers\DashboardWidgetController;
use App\Http\Controllers\DefaultDashboardController;
use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\PersonController;
use App\Http\Controllers\RecycleBinController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\SignedInDeviceController;
use App\Http\Controllers\TagController;
use App\Http\Controllers\TwoFactorController;
use App\Http\Controllers\WebhookController;
use App\Http\Middleware\EnsureCurrentUser;
use Illuminate\Support\Facades\Route;

// Tags page: tags, departments and people, for those allowed to manage them.
Route::prefix('tags')->group(function () {
    Route::get('/departments/create', [DepartmentController::class, 'create'])->middleware('can:departments.create')->name('departments.create');
    Route::post('/departments', [DepartmentController::class, 'store'])->middleware('can:departments.create')->name('departments.store');
    Route::get('/departments/{department}/edit', [DepartmentController::class, 'edit'])->middleware('can:departments.edit')->name('departments.edit');
    Route::put('/departments/{department}', [DepartmentController::class, 'update'])->middleware('can:departments.edit')->name('departments.update');
    Route::delete('/departments/{department}', [DepartmentController::class, 'destroy'])->middleware('can:departments.delete')->name('departments.destroy');

    Route::get('/people/create', [PersonController::class, 'create'])->middleware('can:people.create')->name('people.create');
    Route::post('/people', [PersonController::class, 'store'])->middleware('can:people.create')->name('people.store');
    Route::get('/people/{person}/edit', [PersonController::class, 'edit'])->middleware('can:people.edit')->name('people.edit');
    Route::put('/people/{person}', [PersonController::class, 'update'])->middleware('can:people.edit')->name('people.update');
    Route::post('/people/{person}/deactivate', [AccountStatusController::class, 'deactivate'])->middleware('can:people.edit')->name('people.deactivate');
    Route::post('/people/{person}/reactivate', [AccountStatusController::class, 'reactivate'])->middleware('can:people.edit')->name('people.reactivate');
    Route::post('/people/{person}/invite', [InvitationController::class, 'resend'])->middleware('can:people.edit')->name('people.invite');
    Route::post('/people/{person}/two-factor/reset', [TwoFactorController::class, 'reset'])->middleware('can:people.edit')->name('people.two-factor.reset');
    Route::get('/people.csv', [PersonController::class, 'export'])->middleware('can:people.view')->name('people.export');

    Route::get('/', [TagController::class, 'index'])->middleware('can:tags-page')->name('tags.index');
    Route::get('/create', [TagController::class, 'create'])->middleware('can:tags.create')->name('tags.create');
    Route::post('/', [TagController::class, 'store'])->middleware('can:tags.create')->name('tags.store');
    Route::post('/{tag}/copy', [TagController::class, 'copy'])->whereNumber('tag')->middleware('can:tags.create')->name('tags.copy');
    Route::get('/{tag}/edit', [TagController::class, 'edit'])->whereNumber('tag')->middleware('can:tags.edit')->name('tags.edit');
    Route::put('/{tag}', [TagController::class, 'update'])->whereNumber('tag')->middleware('can:tags.edit')->name('tags.update');
    Route::delete('/{tag}', [TagController::class, 'destroy'])->whereNumber('tag')->middleware('can:tags.delete')->name('tags.destroy');
});

// Dashboards: shared ones for everyone, plus each person's own.
Route::prefix('dashboard')->name('dashboards.')->middleware('can:dashboards.view')->group(function () {
    Route::get('/', [DashboardController::class, 'index'])->name('index');
    Route::get('/create', [DashboardController::class, 'create'])->middleware('can:dashboards.create')->name('create');
    Route::post('/', [DashboardController::class, 'store'])->middleware('can:dashboards.create')->name('store');

    Route::prefix('{dashboard}')->whereNumber('dashboard')->scopeBindings()->group(function () {
        Route::get('/', [DashboardController::class, 'show'])->name('show');
        Route::get('/edit', [DashboardController::class, 'edit'])->name('edit');
        Route::put('/', [DashboardController::class, 'update'])->name('update');
        Route::delete('/', [DashboardController::class, 'destroy'])->name('destroy');
        Route::post('/copy', [DashboardCopyController::class, 'store'])->middleware('can:dashboards.create')->name('copy');
        Route::post('/default', [DefaultDashboardController::class, 'store'])->name('default');

        Route::post('/widgets', [DashboardWidgetController::class, 'store'])->name('widgets.store');
        Route::put('/widgets/order', [DashboardWidgetController::class, 'reorder'])->name('widgets.reorder');
        Route::patch('/widgets/{widget}', [DashboardWidgetController::class, 'update'])->whereNumber('widget')->name('widgets.update');
        Route::delete('/widgets/{widget}', [DashboardWidgetController::class, 'destroy'])->whereNumber('widget')->name('widgets.destroy');
    });
});

// My API tokens, for reading Fort Vale from my own scripts.
Route::prefix('settings/api-tokens')->name('api-tokens.')->middleware('can:api.connect')->controller(ApiTokenController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->name('store');
    Route::delete('/{token}', 'destroy')->whereNumber('token')->name('destroy');
});

// Webhooks: telling other systems when things happen here.
Route::prefix('settings/webhooks')->name('webhooks.')->middleware('can:webhooks.manage')->controller(WebhookController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->name('store');
    Route::put('/{webhook}', 'update')->whereNumber('webhook')->name('update');
    Route::post('/{webhook}/test', 'test')->whereNumber('webhook')->middleware('throttle:10,1')->name('test');
    Route::delete('/{webhook}', 'destroy')->whereNumber('webhook')->name('destroy');
});

// Custom fields: extra fields admins add to some kinds of record.
Route::prefix('settings/custom-fields')->name('custom-fields.')->middleware('can:custom_fields.manage')->controller(CustomFieldController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->name('store');
    Route::put('/{field}', 'update')->whereNumber('field')->name('update');
    Route::post('/{field}/move', 'move')->whereNumber('field')->name('move');
    Route::delete('/{field}', 'destroy')->whereNumber('field')->name('destroy');
});

// Recycle bin: put back records deleted in the last 30 days.
Route::prefix('recycle-bin')->name('recycle-bin.')->middleware('can:recycle_bin.manage')->controller(RecycleBinController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/{record}/restore', 'restore')->whereNumber('record')->name('restore');
    Route::delete('/{record}', 'destroy')->whereNumber('record')->name('destroy');
});

// Personal pages: /{username}/settings and /{username}/actions.
Route::prefix('{user:username}')
    ->middleware(EnsureCurrentUser::class)
    ->scopeBindings()
    ->group(function () {
        Route::get('/settings', [SettingsController::class, 'edit'])->name('settings.edit');
        Route::put('/settings', [SettingsController::class, 'update'])->name('settings.update');
        Route::put('/settings/password', [SettingsController::class, 'updatePassword'])->name('settings.password');
        Route::put('/settings/away', [SettingsController::class, 'updateAway'])->name('settings.away');
        Route::delete('/settings/devices', [SignedInDeviceController::class, 'destroyOthers'])->name('devices.destroy-others');
        Route::post('/settings/two-factor', [TwoFactorController::class, 'start'])->name('two-factor.start');
        Route::post('/settings/two-factor/confirm', [TwoFactorController::class, 'confirm'])->middleware('throttle:10,1')->name('two-factor.confirm');
        Route::post('/settings/two-factor/recovery-codes', [TwoFactorController::class, 'regenerateRecoveryCodes'])->name('two-factor.recovery-codes');
        Route::delete('/settings/two-factor', [TwoFactorController::class, 'destroy'])->name('two-factor.destroy');

        Route::get('/actions', [ActionController::class, 'index'])->middleware('can:actions-page')->name('actions.index');
        Route::get('/actions/create', [ActionController::class, 'create'])->middleware('can:actions.create')->name('actions.create');
        Route::post('/actions', [ActionController::class, 'store'])->middleware('can:actions.create')->name('actions.store');
        Route::get('/actions/{action}/edit', [ActionController::class, 'edit'])->middleware('can:actions.edit')->name('actions.edit');
        Route::put('/actions/{action}', [ActionController::class, 'update'])->middleware('can:actions.edit')->name('actions.update');
        Route::delete('/actions/{action}', [ActionController::class, 'destroy'])->middleware('can:actions.delete')->name('actions.destroy');
        Route::get('/actions/{action}/run', [ActionRunController::class, 'create'])->middleware('can:actions.run')->name('actions.custom.run.form');
        Route::post('/actions/{action}/run', [ActionRunController::class, 'store'])->middleware('can:actions.run')->name('actions.custom.run');
    });
