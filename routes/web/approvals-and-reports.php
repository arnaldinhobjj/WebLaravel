<?php

use App\Http\Controllers\ApprovalController;
use App\Http\Controllers\AssetReportController;
use App\Http\Controllers\BudgetReportController;
use App\Http\Controllers\CarbonReportController;
use App\Http\Controllers\ComplianceReportController;
use App\Http\Controllers\CsvImportController;
use App\Http\Controllers\ExpiringSoonReportController;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\QrLabelController;
use App\Http\Controllers\RegisterExportController;
use App\Http\Controllers\SafetyWeekReportController;
use App\Http\Controllers\SatisfactionReportController;
use App\Http\Controllers\ScheduledReportController;
use App\Http\Controllers\SpaceReportController;
use App\Http\Controllers\TrainingGapsController;
use Illuminate\Support\Facades\Route;

// Approvals: purchase orders and invoices waiting for my decision.
Route::get('/approvals', [ApprovalController::class, 'index'])->middleware('can:approvals')->name('approvals.index');

// Exports: every CSV export I may download.
Route::get('/reports/qr-labels', [QrLabelController::class, 'index'])->name('qr.labels.index');
Route::get('/reports/qr-labels/{type}', [QrLabelController::class, 'show'])->name('qr.labels.show');
Route::get('/scan/{type}/{id}', [QrLabelController::class, 'scan'])->whereNumber('id')->name('qr.scan');
// Importing people, equipment and training records from a CSV file.
Route::prefix('imports/{kind}')->name('imports.')->where(['kind' => 'people|equipment|training'])->controller(CsvImportController::class)->group(function () {
    Route::get('/', 'show')->name('show');
    Route::get('/template.csv', 'template')->name('template');
    Route::post('/', 'store')->middleware('throttle:20,1')->name('store');
});
Route::get('/reports/exports', [ExportController::class, 'index'])->middleware('can:exports-page')->name('reports.exports');
Route::get('/reports/exports/{register}', [RegisterExportController::class, 'show'])->name('reports.exports.register');

// Reports: compliance figures across training, maintenance, incidents, patrols, meters and access.
Route::prefix('reports')->name('reports.')->middleware('can:reports.compliance')->controller(ComplianceReportController::class)->group(function () {
    Route::get('/compliance', 'index')->name('compliance');
    Route::get('/compliance/export', 'export')->name('compliance.export');
});

// Reports: who is missing training their teams require.
Route::prefix('reports')->name('reports.')->middleware('can:training.view')->controller(TrainingGapsController::class)->group(function () {
    Route::get('/training-gaps', 'index')->name('training-gaps');
    Route::get('/training-gaps/export', 'export')->name('training-gaps.export');
});

// Reports: equipment by category and building, at cost and at book value.
Route::prefix('reports')->name('reports.')->middleware('can:reports.assets')->controller(AssetReportController::class)->group(function () {
    Route::get('/assets', 'index')->name('assets');
    Route::get('/assets/export', 'export')->name('assets.export');
});

// Reports: each department's budget against its approved orders, month by month.
Route::prefix('reports')->name('reports.')->middleware('can:budgets.view')->controller(BudgetReportController::class)->group(function () {
    Route::get('/budget', 'index')->name('budget');
    Route::get('/budget/export', 'export')->name('budget.export');
});

// Reports: carbon emissions by scope from what the registers record.
Route::prefix('reports')->name('reports.')->middleware('can:reports.carbon')->controller(CarbonReportController::class)->group(function () {
    Route::get('/carbon', 'index')->name('carbon');
    Route::get('/carbon/export', 'export')->name('carbon.export');
});

// Reports: what runs out soon across every register I can see.
Route::prefix('reports')->name('reports.')->middleware('can:expiring-soon')->controller(ExpiringSoonReportController::class)->group(function () {
    Route::get('/expiring', 'index')->name('expiring');
    Route::get('/expiring/export', 'export')->name('expiring.export');
});

// Reports: which reports I get emailed as a PDF.
Route::prefix('reports/emailed')->name('reports.scheduled')->controller(ScheduledReportController::class)->group(function () {
    Route::get('/', 'index');
    Route::put('/', 'update')->name('.update');
    Route::get('/{report}.pdf', 'preview')->where('report', '[a-z_]+')->name('.preview');
});

// Reports: a week of health and safety at a glance.
Route::get('/reports/satisfaction', [SatisfactionReportController::class, 'index'])->middleware('can:tickets.view_all')->name('reports.satisfaction');
Route::get('/reports/safety-week', [SafetyWeekReportController::class, 'index'])->middleware('can:safety-week')->name('reports.safety-week');

// Reports: how much of the office is used, desks, rooms and days in.
Route::prefix('reports')->name('reports.')->middleware('can:reports.space')->controller(SpaceReportController::class)->group(function () {
    Route::get('/space', 'index')->name('space');
    Route::get('/space/export', 'export')->name('space.export');
});
