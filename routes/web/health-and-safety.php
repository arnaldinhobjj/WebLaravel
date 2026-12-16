<?php

use App\Http\Controllers\ActivityController;
use App\Http\Controllers\AfterHoursController;
use App\Http\Controllers\AsbestosController;
use App\Http\Controllers\CleaningController;
use App\Http\Controllers\CorrectiveActionController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\FridgeController;
use App\Http\Controllers\GrittingController;
use App\Http\Controllers\IncidentController;
use App\Http\Controllers\IncidentReportPointController;
use App\Http\Controllers\KnowledgeBaseController;
use App\Http\Controllers\LiftingEquipmentController;
use App\Http\Controllers\LoneWorkingController;
use App\Http\Controllers\MeetingController;
use App\Http\Controllers\OnCallController;
use App\Http\Controllers\PatController;
use App\Http\Controllers\PestControlController;
use App\Http\Controllers\PolicyController;
use App\Http\Controllers\PpeController;
use App\Http\Controllers\SkillController;
use App\Http\Controllers\SosController;
use App\Http\Controllers\WaterHygieneController;
use Illuminate\Support\Facades\Route;

// Activity: what happened recently across Fort Vale, as far as you may see it.
Route::get('/activity', [ActivityController::class, 'index'])->name('activity.index');

// Incidents: report one, follow your reports; investigators see and close them all.
Route::prefix('incidents')->name('incidents.')->middleware('can:incidents.view')->controller(IncidentController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/report', 'create')->middleware('can:incidents.create')->name('create');
    Route::get('/posters', [IncidentReportPointController::class, 'index'])->middleware('can:incidents.edit')->name('posters');
    Route::post('/posters', [IncidentReportPointController::class, 'store'])->middleware('can:incidents.edit')->name('posters.store');
    Route::get('/posters/{point}', [IncidentReportPointController::class, 'show'])->whereNumber('point')->middleware('can:incidents.edit')->name('posters.show');
    Route::delete('/posters/{point}', [IncidentReportPointController::class, 'destroy'])->whereNumber('point')->middleware('can:incidents.edit')->name('posters.destroy');
    Route::post('/', 'store')->middleware('can:incidents.create')->name('store');
    Route::get('/{incident}', 'show')->whereNumber('incident')->name('show');
    Route::patch('/{incident}', 'update')->whereNumber('incident')->middleware('can:incidents.edit')->name('update');
    Route::post('/{incident}/notes', 'storeNote')->whereNumber('incident')->name('notes.store');
    Route::put('/{incident}/riddor', 'updateRiddor')->whereNumber('incident')->middleware('can:incidents.edit')->name('riddor.update');
    Route::put('/{incident}/root-cause', 'updateRootCause')->whereNumber('incident')->middleware('can:incidents.edit')->name('root-cause.update');
});

// Corrective actions: follow-up work from incidents and risks, with an owner and a due date.
Route::get('/corrective-actions', [CorrectiveActionController::class, 'index'])->middleware('can:corrective-actions')->name('corrective-actions.index');
Route::post('/incidents/{incident}/actions', [CorrectiveActionController::class, 'storeForIncident'])->whereNumber('incident')->middleware(['can:incidents.view', 'can:incidents.edit'])->name('incidents.actions.store');
Route::post('/risks/{risk}/actions', [CorrectiveActionController::class, 'storeForRisk'])->whereNumber('risk')->middleware(['can:risks.view', 'can:risks.edit'])->name('risks.actions.store');
Route::post('/corrective-actions/{action}/done', [CorrectiveActionController::class, 'complete'])->whereNumber('action')->name('corrective-actions.done');
Route::delete('/corrective-actions/{action}', [CorrectiveActionController::class, 'destroy'])->whereNumber('action')->name('corrective-actions.destroy');

// PPE: protective equipment issued to people and when to replace it.
Route::get('/ppe/people/{person}', [PpeController::class, 'person'])->whereNumber('person')->name('ppe.person');
Route::prefix('ppe')->name('ppe.')->middleware('can:ppe.view')->controller(PpeController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->middleware('can:ppe.create')->name('store');
    Route::post('/{issue}/returned', 'returned')->whereNumber('issue')->middleware('can:ppe.edit')->name('returned');
    Route::post('/{issue}/replace', 'replace')->whereNumber('issue')->middleware(['can:ppe.create', 'can:ppe.edit'])->name('replace');
    Route::delete('/{issue}', 'destroy')->whereNumber('issue')->middleware('can:ppe.edit')->name('destroy');
});

// Meetings: minutes and the actions agreed.
Route::prefix('meetings')->name('meetings.')->middleware('can:meetings.view')->controller(MeetingController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/create', 'create')->middleware('can:meetings.create')->name('create');
    Route::post('/', 'store')->middleware('can:meetings.create')->name('store');
    Route::prefix('/{meeting}')->whereNumber('meeting')->group(function () {
        Route::get('/', 'show')->name('show');
        Route::get('/edit', 'edit')->name('edit');
        Route::put('/', 'update')->name('update');
        Route::delete('/', 'destroy')->name('destroy');
        Route::post('/actions', 'storeAction')->name('actions.store');
        Route::post('/actions/{action}/toggle', 'toggleAction')->whereNumber('action')->name('actions.toggle');
        Route::delete('/actions/{action}', 'destroyAction')->whereNumber('action')->name('actions.destroy');
    });
});

// Skills matrix: who can do what, and skills too few people can cover.
Route::prefix('skills')->name('skills.')->middleware('can:skills.view')->controller(SkillController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'storeSkill')->middleware('can:skills.edit')->name('store');
    Route::put('/{skill}', 'updateSkill')->whereNumber('skill')->middleware('can:skills.edit')->name('update');
    Route::delete('/{skill}', 'destroySkill')->whereNumber('skill')->middleware('can:skills.edit')->name('destroy');
    Route::get('/people/{person}', 'person')->whereNumber('person')->name('person');
    Route::put('/people/{person}', 'savePerson')->whereNumber('person')->name('person.save');
});

// Knowledge base: how-to articles to search before raising a ticket.
Route::prefix('knowledge-base')->name('kb.')->middleware('can:knowledge_base.view')->controller(KnowledgeBaseController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/suggest', 'suggest')->middleware('throttle:60,1')->name('suggest');
    Route::get('/create', 'create')->middleware('can:knowledge_base.create')->name('create');
    Route::post('/', 'store')->middleware('can:knowledge_base.create')->name('store');
    Route::prefix('/{article}')->whereNumber('article')->group(function () {
        Route::get('/', 'show')->name('show');
        Route::get('/edit', 'edit')->name('edit');
        Route::put('/', 'update')->name('update');
        Route::delete('/', 'destroy')->middleware('can:knowledge_base.delete')->name('destroy');
        Route::post('/vote', 'vote')->name('vote');
    });
});

// Events: sign up for a place, or the waiting list when full.
Route::prefix('events')->name('events.')->middleware('can:events.view')->controller(EventController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/create', 'create')->middleware('can:events.create')->name('create');
    Route::post('/', 'store')->middleware('can:events.create')->name('store');
    Route::prefix('/{event}')->whereNumber('event')->group(function () {
        Route::get('/', 'show')->name('show');
        Route::get('/edit', 'edit')->name('edit');
        Route::put('/', 'update')->name('update');
        Route::post('/cancel', 'cancel')->name('cancel');
        Route::post('/signup', 'signUp')->name('signup');
        Route::delete('/signup', 'withdraw')->name('withdraw');
        Route::get('/calendar.ics', 'calendar')->name('calendar');
    });
});

// Policies: people read and confirm them; a new version asks again.
Route::prefix('policies')->name('policies.')->middleware('can:policies.view')->controller(PolicyController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/create', 'create')->middleware('can:policies.create')->name('create');
    Route::post('/', 'store')->middleware('can:policies.create')->name('store');
    Route::get('/{policy}', 'show')->whereNumber('policy')->name('show');
    Route::post('/{policy}/confirm', 'confirm')->whereNumber('policy')->name('confirm');
    Route::get('/{policy}/edit', 'edit')->whereNumber('policy')->middleware('can:policies.edit')->name('edit');
    Route::put('/{policy}', 'update')->whereNumber('policy')->middleware('can:policies.edit')->name('update');
    Route::delete('/{policy}', 'destroy')->whereNumber('policy')->middleware('can:policies.delete')->name('destroy');
});

// Cleaning: areas on a daily, weekly or monthly schedule, signed off when cleaned.
Route::prefix('cleaning')->name('cleaning.')->middleware('can:cleaning.view')->controller(CleaningController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'storeArea')->middleware('can:cleaning.edit')->name('areas.store');
    Route::post('/{area}/cleaned', 'log')->whereNumber('area')->middleware('can:cleaning.log')->name('log');
    Route::delete('/{area}', 'destroyArea')->whereNumber('area')->middleware('can:cleaning.edit')->name('areas.destroy');
});

// Out of hours: requests to be on site outside normal hours, approved by security.
Route::prefix('out-of-hours')->name('after-hours.')->middleware('can:after_hours.view')->controller(AfterHoursController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->middleware('can:after_hours.create')->name('store');
    Route::prefix('/{afterHours}')->whereNumber('afterHours')->group(function () {
        Route::post('/approve', 'approve')->middleware('can:after_hours.approve')->name('approve');
        Route::post('/decline', 'decline')->middleware('can:after_hours.approve')->name('decline');
        Route::post('/cancel', 'cancel')->name('cancel');
    });
});

// Lifting equipment: LOLER register and thorough examinations.
Route::prefix('lifting')->name('lifting.')->middleware('can:lifting.view')->controller(LiftingEquipmentController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->middleware('can:lifting.edit')->name('store');
    Route::prefix('/{equipment}')->whereNumber('equipment')->group(function () {
        Route::get('/', 'show')->name('show');
        Route::put('/', 'update')->middleware('can:lifting.edit')->name('update');
        Route::post('/retire', 'retire')->middleware('can:lifting.edit')->name('retire');
        Route::post('/examinations', 'storeExamination')->middleware('can:lifting.edit')->name('examinations.store');
    });
});

// Gritting: winter gritting rounds, the areas they cover and salt stock.
Route::prefix('gritting')->name('gritting.')->middleware('can:gritting.view')->controller(GrittingController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/runs', 'storeRun')->middleware('can:gritting.log')->name('runs.store');
    Route::post('/deliveries', 'storeDelivery')->middleware('can:gritting.edit')->name('deliveries.store');
    Route::post('/areas', 'storeArea')->middleware('can:gritting.edit')->name('areas.store');
    Route::post('/areas/{area}/toggle', 'toggleArea')->whereNumber('area')->middleware('can:gritting.edit')->name('areas.toggle');
});

// Fridges: daily temperature readings of fridges and freezers.
Route::prefix('fridges')->name('fridges.')->middleware('can:fridges.view')->controller(FridgeController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->middleware('can:fridges.edit')->name('store');
    Route::prefix('/{fridge}')->whereNumber('fridge')->group(function () {
        Route::get('/', 'show')->name('show');
        Route::put('/', 'update')->middleware('can:fridges.edit')->name('update');
        Route::post('/retire', 'retire')->middleware('can:fridges.edit')->name('retire');
        Route::post('/readings', 'storeReading')->middleware('can:fridges.log')->name('readings.store');
    });
});

// Asbestos: the register of asbestos-containing materials and their inspections.
Route::prefix('asbestos')->name('asbestos.')->middleware('can:asbestos.view')->controller(AsbestosController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->middleware('can:asbestos.edit')->name('store');
    Route::prefix('/{item}')->whereNumber('item')->group(function () {
        Route::get('/', 'show')->name('show');
        Route::put('/', 'update')->middleware('can:asbestos.edit')->name('update');
        Route::post('/remove', 'remove')->middleware('can:asbestos.edit')->name('remove');
        Route::post('/inspections', 'storeInspection')->middleware('can:asbestos.edit')->name('inspections.store');
    });
});

// PAT testing: portable appliances and their electrical safety tests.
Route::prefix('pat')->name('pat.')->middleware('can:pat.view')->controller(PatController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->middleware('can:pat.edit')->name('store');
    Route::prefix('/{appliance}')->whereNumber('appliance')->group(function () {
        Route::get('/', 'show')->name('show');
        Route::put('/', 'update')->middleware('can:pat.edit')->name('update');
        Route::post('/retire', 'retire')->middleware('can:pat.edit')->name('retire');
        Route::post('/tests', 'storeTest')->middleware('can:pat.test')->name('tests.store');
    });
});

// Pest control: sightings and contractor visits.
Route::prefix('pests')->name('pests.')->middleware('can:pests.view')->controller(PestControlController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/sightings', 'storeSighting')->middleware('can:pests.create')->name('sightings.store');
    Route::post('/sightings/{sighting}/resolve', 'resolve')->whereNumber('sighting')->middleware('can:pests.edit')->name('sightings.resolve');
    Route::post('/visits', 'storeVisit')->middleware('can:pests.edit')->name('visits.store');
});

// Water hygiene: flushing little-used outlets and temperature checks.
Route::prefix('water')->name('water.')->middleware('can:water.view')->controller(WaterHygieneController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'storeOutlet')->middleware('can:water.edit')->name('outlets.store');
    Route::post('/{outlet}/flush', 'flush')->whereNumber('outlet')->middleware('can:water.log')->name('flush');
    Route::post('/{outlet}/temperature', 'temperature')->whereNumber('outlet')->middleware('can:water.log')->name('temperature');
    Route::delete('/{outlet}', 'destroyOutlet')->whereNumber('outlet')->middleware('can:water.edit')->name('outlets.destroy');
});

// On call: who to ring out of hours, week by week.
Route::prefix('on-call')->name('on-call.')->middleware('can:on_call.view')->controller(OnCallController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'assign')->middleware('can:on_call.edit')->name('assign');
});

// Lone working: check-ins for people working on their own.
Route::prefix('lone-working')->name('lone-working.')->middleware('can:lone_working.view')->controller(LoneWorkingController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'start')->middleware('can:lone_working.create')->name('start');
    Route::post('/{session}/check-in', 'checkIn')->whereNumber('session')->name('check-in');
    Route::post('/{session}/finish', 'finish')->whereNumber('session')->name('finish');
});
Route::prefix('lone-working/sos')->name('sos.')->middleware('can:lone_working.view')->controller(SosController::class)->group(function () {
    Route::post('/', 'store')->middleware('throttle:10,1')->name('store');
    Route::post('/{alert}/acknowledge', 'acknowledge')->whereNumber('alert')->name('acknowledge');
    Route::post('/{alert}/resolve', 'resolve')->whereNumber('alert')->name('resolve');
});
