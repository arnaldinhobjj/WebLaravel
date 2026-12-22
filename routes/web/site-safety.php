<?php

use App\Http\Controllers\BuildingCertificateController;
use App\Http\Controllers\DefibrillatorController;
use App\Http\Controllers\EmergencyLightingController;
use App\Http\Controllers\EvacuationPlanController;
use App\Http\Controllers\FindController;
use App\Http\Controllers\FireDoorController;
use App\Http\Controllers\FireRiskController;
use App\Http\Controllers\FireSafetyController;
use App\Http\Controllers\ForkliftController;
use App\Http\Controllers\InspectionController;
use App\Http\Controllers\InspectionScheduleController;
use App\Http\Controllers\LadderController;
use App\Http\Controllers\LevController;
use App\Http\Controllers\LostItemController;
use App\Http\Controllers\RackingController;
use App\Http\Controllers\RiskController;
use App\Http\Controllers\SafetyRoleController;
use App\Http\Controllers\SafetyStationController;
use App\Http\Controllers\SiteKeyController;
use App\Http\Controllers\WasteController;
use App\Http\Controllers\WorkPermitController;
use Illuminate\Support\Facades\Route;

Route::prefix('risks')->name('risks.')->middleware('can:risks.view')->controller(RiskController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/create', 'create')->middleware('can:risks.create')->name('create');
    Route::post('/', 'store')->middleware('can:risks.create')->name('store');
    Route::prefix('{risk}')->whereNumber('risk')->group(function () {
        Route::get('/', 'show')->name('show');
        Route::get('/edit', 'edit')->middleware('can:risks.edit')->name('edit');
        Route::put('/', 'update')->middleware('can:risks.edit')->name('update');
        Route::post('/review', 'review')->middleware('can:risks.edit')->name('review');
        Route::post('/close', 'close')->middleware('can:risks.edit')->name('close');
        Route::delete('/', 'destroy')->middleware('can:risks.delete')->name('destroy');
    });
});

Route::prefix('lost-property')->name('lost-property.')->middleware('can:lost_property.view')->controller(LostItemController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/create', 'create')->middleware('can:lost_property.create')->name('create');
    Route::post('/', 'store')->middleware('can:lost_property.create')->name('store');
    Route::get('/{item}', 'show')->whereNumber('item')->name('show');
    Route::post('/{item}/close', 'close')->whereNumber('item')->middleware('can:lost_property.edit')->name('close');
    Route::delete('/{item}', 'destroy')->whereNumber('item')->middleware('can:lost_property.delete')->name('destroy');
});

// Permits to work: dangerous work approved by someone else and closed out when safe.
Route::prefix('permits')->name('permits.')->middleware('can:work_permits.view')->controller(WorkPermitController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/create', 'create')->middleware('can:work_permits.create')->name('create');
    Route::post('/', 'store')->middleware('can:work_permits.create')->name('store');
    Route::get('/{permit}', 'show')->whereNumber('permit')->name('show');
    Route::post('/{permit}/decide', 'decide')->whereNumber('permit')->middleware('can:work_permits.approve')->name('decide');
    Route::post('/{permit}/close', 'close')->whereNumber('permit')->name('close');
    Route::post('/{permit}/cancel', 'cancel')->whereNumber('permit')->name('cancel');
});

// Keys: the physical keys and who has a copy.
Route::prefix('keys')->name('keys.')->middleware('can:keys.view')->controller(SiteKeyController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/create', 'create')->middleware('can:keys.create')->name('create');
    Route::post('/', 'store')->middleware('can:keys.create')->name('store');
    Route::prefix('{key}')->whereNumber('key')->group(function () {
        Route::get('/', 'show')->name('show');
        Route::get('/edit', 'edit')->middleware('can:keys.edit')->name('edit');
        Route::put('/', 'update')->middleware('can:keys.edit')->name('update');
        Route::delete('/', 'destroy')->middleware('can:keys.delete')->name('destroy');
        Route::post('/issue', 'issue')->middleware('can:keys.edit')->name('issue');
        Route::post('/issues/{issue}/return', 'return')->whereNumber('issue')->middleware('can:keys.edit')->name('return');
    });
});

// Inspections: checklists, inspections carried out against them, and actions for failed items.
Route::prefix('inspections')->name('inspections.')->middleware('can:inspections.view')->controller(InspectionController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->middleware('can:inspections.create')->name('store');
    Route::get('/checklists', 'templates')->middleware('can:inspections.edit')->name('templates');
    Route::post('/checklists', 'storeTemplate')->middleware('can:inspections.edit')->name('templates.store');
    Route::get('/checklists/{template}/edit', 'editTemplate')->whereNumber('template')->middleware('can:inspections.edit')->name('templates.edit');
    Route::put('/checklists/{template}', 'updateTemplate')->whereNumber('template')->middleware('can:inspections.edit')->name('templates.update');
    Route::delete('/checklists/{template}', 'destroyTemplate')->whereNumber('template')->middleware('can:inspections.edit')->name('templates.destroy');
    Route::get('/schedule', [InspectionScheduleController::class, 'index'])->name('schedule');
    Route::post('/schedule', [InspectionScheduleController::class, 'store'])->middleware('can:inspections.edit')->name('schedule.store');
    Route::get('/schedule/{schedule}/edit', [InspectionScheduleController::class, 'edit'])->whereNumber('schedule')->middleware('can:inspections.edit')->name('schedule.edit');
    Route::put('/schedule/{schedule}', [InspectionScheduleController::class, 'update'])->whereNumber('schedule')->middleware('can:inspections.edit')->name('schedule.update');
    Route::delete('/schedule/{schedule}', [InspectionScheduleController::class, 'destroy'])->whereNumber('schedule')->middleware('can:inspections.edit')->name('schedule.destroy');
    Route::post('/schedule/{schedule}/start', [InspectionScheduleController::class, 'start'])->whereNumber('schedule')->middleware('can:inspections.create')->name('schedule.start');
    Route::post('/items/{item}/actions', 'storeAction')->whereNumber('item')->middleware('can:inspections.edit')->name('items.actions.store');
    Route::get('/{inspection}', 'show')->whereNumber('inspection')->name('show');
    Route::put('/{inspection}', 'update')->whereNumber('inspection')->middleware('can:inspections.create')->name('update');
    Route::delete('/{inspection}', 'destroy')->whereNumber('inspection')->middleware('can:inspections.delete')->name('destroy');
});

// The search box: people, keys, parking, permits to work, fleet and policies.
Route::get('/find', FindController::class)->middleware('throttle:120,1')->name('find');

// Fire safety: weekly alarm tests by call point, fire drills and extinguishers.
Route::prefix('fire-safety')->name('fire-safety.')->middleware('can:fire_safety.view')->controller(FireSafetyController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/tests', 'storeTest')->middleware('can:fire_safety.edit')->name('tests.store');
    Route::post('/drills', 'storeDrill')->middleware('can:fire_safety.edit')->name('drills.store');
    Route::post('/call-points', 'storeCallPoint')->middleware('can:fire_safety.edit')->name('call-points.store');
    Route::delete('/call-points/{callPoint}', 'destroyCallPoint')->whereNumber('callPoint')->middleware('can:fire_safety.edit')->name('call-points.destroy');
    Route::post('/extinguishers', 'storeExtinguisher')->middleware('can:fire_safety.edit')->name('extinguishers.store');
    Route::post('/extinguishers/{extinguisher}/serviced', 'serviceExtinguisher')->whereNumber('extinguisher')->middleware('can:fire_safety.edit')->name('extinguishers.serviced');
    Route::delete('/extinguishers/{extinguisher}', 'destroyExtinguisher')->whereNumber('extinguisher')->middleware('can:fire_safety.edit')->name('extinguishers.destroy');
});

// Emergency lighting: monthly flick tests and annual full-duration tests.
Route::prefix('emergency-lighting')->name('emergency-lighting.')->middleware('can:fire_safety.view')->controller(EmergencyLightingController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->middleware('can:fire_safety.edit')->name('store');
    Route::post('/rounds', 'storeRound')->middleware('can:fire_safety.edit')->name('rounds.store');
    Route::prefix('/{light}')->whereNumber('light')->group(function () {
        Route::get('/', 'show')->name('show');
        Route::put('/', 'update')->middleware('can:fire_safety.edit')->name('update');
        Route::post('/retire', 'retire')->middleware('can:fire_safety.edit')->name('retire');
        Route::post('/tests', 'storeTest')->middleware('can:fire_safety.edit')->name('tests.store');
    });
});

// Fire doors: the register and its inspections against the checklist.
Route::prefix('fire-doors')->name('fire-doors.')->middleware('can:fire_safety.view')->controller(FireDoorController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->middleware('can:fire_safety.edit')->name('store');
    Route::prefix('/{door}')->whereNumber('door')->group(function () {
        Route::get('/', 'show')->name('show');
        Route::put('/', 'update')->middleware('can:fire_safety.edit')->name('update');
        Route::post('/retire', 'retire')->middleware('can:fire_safety.edit')->name('retire');
        Route::post('/inspections', 'storeInspection')->middleware('can:fire_safety.edit')->name('inspections.store');
    });
});

// Fire risk assessments: the one in force for each building and its actions.
Route::prefix('fire-risk')->name('fire-risk.')->middleware('can:fire_safety.view')->controller(FireRiskController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->middleware('can:fire_safety.edit')->name('store');
    Route::prefix('/{assessment}')->whereNumber('assessment')->group(function () {
        Route::get('/', 'show')->name('show');
        Route::post('/actions', 'storeAction')->middleware('can:fire_safety.edit')->name('actions.store');
        Route::post('/actions/{action}/done', 'completeAction')->whereNumber('action')->middleware('can:fire_safety.edit')->name('actions.done');
    });
});

// Building certificates: gas safety, EICR, EPC, services, with expiry dates.
Route::prefix('building-certificates')->name('building-certificates.')->middleware('can:building_certificates.view')->controller(BuildingCertificateController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->middleware('can:building_certificates.edit')->name('store');
    Route::get('/{certificate}', 'show')->whereNumber('certificate')->name('show');
    Route::delete('/{certificate}', 'destroy')->whereNumber('certificate')->middleware('can:building_certificates.edit')->name('destroy');
});

// Racking: runs, monthly and yearly inspections, and damage anyone can report.
Route::prefix('racking')->name('racking.')->middleware('can:racking.view')->controller(RackingController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->middleware('can:racking.edit')->name('store');
    Route::prefix('/{run}')->whereNumber('run')->group(function () {
        Route::get('/', 'show')->name('show');
        Route::put('/', 'update')->middleware('can:racking.edit')->name('update');
        Route::post('/retire', 'retire')->middleware('can:racking.edit')->name('retire');
        Route::post('/inspections', 'storeInspection')->middleware('can:racking.edit')->name('inspections.store');
        Route::post('/damages', 'storeDamage')->middleware('can:racking.report')->name('damages.store');
        Route::post('/damages/{damage}/repaired', 'repairDamage')->whereNumber('damage')->middleware('can:racking.edit')->name('damages.repair');
    });
});

// Forklifts: trucks, the daily pre-use check, and operator licences.
Route::prefix('forklifts')->name('forklifts.')->middleware('can:forklifts.view')->controller(ForkliftController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->middleware('can:forklifts.edit')->name('store');
    Route::post('/operators', 'storeOperator')->middleware('can:forklifts.edit')->name('operators.store');
    Route::delete('/operators/{operator}', 'destroyOperator')->whereNumber('operator')->middleware('can:forklifts.edit')->name('operators.destroy');
    Route::prefix('/{forklift}')->whereNumber('forklift')->group(function () {
        Route::get('/', 'show')->name('show');
        Route::put('/', 'update')->middleware('can:forklifts.edit')->name('update');
        Route::post('/retire', 'retire')->middleware('can:forklifts.edit')->name('retire');
        Route::post('/checks', 'storeCheck')->middleware('can:forklifts.check')->name('checks.store');
    });
});

// Extraction (LEV): systems and their COSHH thorough examinations.
Route::prefix('lev')->name('lev.')->middleware('can:lev.view')->controller(LevController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->middleware('can:lev.edit')->name('store');
    Route::prefix('/{system}')->whereNumber('system')->group(function () {
        Route::get('/', 'show')->name('show');
        Route::put('/', 'update')->middleware('can:lev.edit')->name('update');
        Route::post('/retire', 'retire')->middleware('can:lev.edit')->name('retire');
        Route::post('/examinations', 'storeExamination')->middleware('can:lev.edit')->name('examinations.store');
    });
});

// Evacuation plans (PEEPs): seen by the person, their buddies and fire wardens.
Route::prefix('evacuation-plans')->name('peeps.')->middleware('can:peeps.view')->controller(EvacuationPlanController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/new', 'create')->middleware('can:peeps.edit')->name('create');
    Route::post('/', 'store')->middleware('can:peeps.edit')->name('store');
    Route::prefix('/{plan}')->whereNumber('plan')->group(function () {
        Route::get('/', 'show')->name('show');
        Route::put('/', 'update')->middleware('can:peeps.edit')->name('update');
        Route::delete('/', 'destroy')->middleware('can:peeps.edit')->name('destroy');
        Route::post('/agree', 'agree')->name('agree');
    });
});

// Safety roles: first aiders, fire marshals and the cover each building needs.
Route::prefix('safety-roles')->name('safety-roles.')->middleware('can:safety_roles.view')->controller(SafetyRoleController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/roles', 'storeRole')->middleware('can:safety_roles.edit')->name('roles.store');
    Route::post('/holders', 'storeHolder')->middleware('can:safety_roles.edit')->name('holders.store');
    Route::delete('/holders/{holder}', 'destroyHolder')->whereNumber('holder')->middleware('can:safety_roles.edit')->name('holders.destroy');
    Route::post('/targets', 'storeTarget')->middleware('can:safety_roles.edit')->name('targets.store');
});

// Ladders: the register and its detailed inspections.
Route::prefix('ladders')->name('ladders.')->middleware('can:ladders.view')->controller(LadderController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->middleware('can:ladders.edit')->name('store');
    Route::prefix('/{ladder}')->whereNumber('ladder')->group(function () {
        Route::get('/', 'show')->name('show');
        Route::put('/', 'update')->middleware('can:ladders.edit')->name('update');
        Route::post('/retire', 'retire')->middleware('can:ladders.edit')->name('retire');
        Route::post('/inspections', 'storeInspection')->middleware('can:ladders.edit')->name('inspections.store');
    });
});

// Defibrillators: where they are, weekly checks and pad and battery expiry.
Route::prefix('defibrillators')->name('defibrillators.')->middleware('can:defibrillators.view')->controller(DefibrillatorController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->middleware('can:defibrillators.edit')->name('store');
    Route::prefix('/{defibrillator}')->whereNumber('defibrillator')->group(function () {
        Route::get('/', 'show')->name('show');
        Route::put('/', 'update')->middleware('can:defibrillators.edit')->name('update');
        Route::post('/retire', 'retire')->middleware('can:defibrillators.edit')->name('retire');
        Route::post('/checks', 'storeCheck')->middleware('can:defibrillators.edit')->name('checks.store');
    });
});

// Eyewash stations, drench showers and spill kits, and their checks.
Route::prefix('safety-stations')->name('safety-stations.')->middleware('can:safety_stations.view')->controller(SafetyStationController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->middleware('can:safety_stations.edit')->name('store');
    Route::prefix('/{station}')->whereNumber('station')->group(function () {
        Route::get('/', 'show')->name('show');
        Route::put('/', 'update')->middleware('can:safety_stations.edit')->name('update');
        Route::post('/retire', 'retire')->middleware('can:safety_stations.edit')->name('retire');
        Route::post('/checks', 'storeCheck')->middleware('can:safety_stations.check')->name('checks.store');
    });
});

// Waste: collections by stream, monthly totals and the recycling rate.
Route::prefix('waste')->name('waste.')->middleware('can:waste.view')->controller(WasteController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/export', 'export')->name('export');
    Route::post('/', 'store')->middleware('can:waste.create')->name('store');
    Route::delete('/{collection}', 'destroy')->whereNumber('collection')->middleware('can:waste.delete')->name('destroy');
});
