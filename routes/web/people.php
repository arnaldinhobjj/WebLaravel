<?php

use App\Http\Controllers\AppraisalController;
use App\Http\Controllers\DeskController;
use App\Http\Controllers\DrivingLicenceController;
use App\Http\Controllers\DseController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\FirstAidController;
use App\Http\Controllers\FloorPlanController;
use App\Http\Controllers\HealthSurveillanceController;
use App\Http\Controllers\InductionController;
use App\Http\Controllers\LeaverController;
use App\Http\Controllers\LockerController;
use App\Http\Controllers\MailroomController;
use App\Http\Controllers\MileageController;
use App\Http\Controllers\OnboardingController;
use App\Http\Controllers\OvertimeController;
use App\Http\Controllers\PettyCashController;
use App\Http\Controllers\ProbationController;
use App\Http\Controllers\PulseController;
use App\Http\Controllers\RightToWorkController;
use App\Http\Controllers\SicknessController;
use App\Http\Controllers\SubstanceController;
use App\Http\Controllers\SuggestionController;
use App\Http\Controllers\ThanksController;
use App\Http\Controllers\TimesheetController;
use App\Http\Controllers\ToolboxTalkController;
use App\Http\Controllers\TrainingController;
use App\Http\Controllers\TrainingQuizController;
use App\Http\Controllers\TrainingRequestController;
use App\Http\Controllers\WhereaboutsController;
use Illuminate\Support\Facades\Route;

// Site inductions for staff and contractors.
Route::prefix('inductions')->name('inductions.')->middleware('can:inductions.view')->controller(InductionController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->middleware('can:inductions.edit')->name('store');
    Route::post('/{induction}/renew', 'renew')->whereNumber('induction')->middleware('can:inductions.edit')->name('renew');
    Route::delete('/{induction}', 'destroy')->whereNumber('induction')->middleware('can:inductions.edit')->name('destroy');
});

// Onboarding: new starter checklists from a standard task list.
Route::prefix('onboarding')->name('onboarding.')->middleware('can:onboarding.view')->controller(OnboardingController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->middleware('can:onboarding.edit')->name('store');
    Route::post('/tasks', 'storeTask')->middleware('can:onboarding.edit')->name('tasks.store');
    Route::delete('/tasks/{task}', 'destroyTask')->whereNumber('task')->middleware('can:onboarding.edit')->name('tasks.destroy');
    Route::get('/{checklist}', 'show')->whereNumber('checklist')->name('show');
    Route::post('/{checklist}/items/{item}', 'toggle')->whereNumber(['checklist', 'item'])->middleware('can:onboarding.edit')->name('toggle');
    Route::delete('/{checklist}', 'destroy')->whereNumber('checklist')->middleware('can:onboarding.edit')->name('destroy');
});

// Driver checks: DVLA licence checks for people who drive for work.
Route::prefix('driver-checks')->name('driving-licences.')->middleware('can:driving_licences.view')->controller(DrivingLicenceController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/{person}', 'show')->whereNumber('person')->name('show');
    Route::post('/{person}', 'store')->whereNumber('person')->middleware('can:driving_licences.edit')->name('store');
});

// Health surveillance: who needs which checks and the outcomes. HR only.
Route::prefix('health-surveillance')->name('health-surveillance.')->middleware('can:health_surveillance.view')->controller(HealthSurveillanceController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/enrolments', 'storeEnrolment')->middleware('can:health_surveillance.edit')->name('enrolments.store');
    Route::delete('/enrolments/{enrolment}', 'destroyEnrolment')->whereNumber('enrolment')->middleware('can:health_surveillance.edit')->name('enrolments.destroy');
    Route::get('/{person}', 'show')->whereNumber('person')->name('show');
    Route::post('/{person}', 'storeCheck')->whereNumber('person')->middleware('can:health_surveillance.edit')->name('checks.store');
});

// One-to-ones and appraisals: managers write them up, the person adds their notes.
Route::prefix('one-to-ones')->name('appraisals.')->middleware('can:appraisals.view')->controller(AppraisalController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/people/{person}', 'show')->whereNumber('person')->name('show');
    Route::post('/people/{person}', 'store')->whereNumber('person')->middleware('can:appraisals.edit')->name('store');
    Route::patch('/{meeting}/my-notes', 'updateReportNotes')->whereNumber('meeting')->name('notes.update');
});

// Probation: HR start one per new starter; their manager holds the reviews.
Route::prefix('probation')->name('probation.')->middleware('can:probation.view')->controller(ProbationController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->middleware('can:probation.edit')->name('store');
    Route::get('/{probation}', 'show')->whereNumber('probation')->name('show');
    Route::post('/{probation}/reviews', 'storeReview')->whereNumber('probation')->middleware('can:probation.edit')->name('reviews.store');
});

// Right to work: checks on file and follow-ups for time-limited permission. HR only.
Route::prefix('right-to-work')->name('right-to-work.')->middleware('can:right_to_work.view')->controller(RightToWorkController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/{person}', 'show')->whereNumber('person')->name('show');
    Route::post('/{person}', 'store')->whereNumber('person')->middleware('can:right_to_work.edit')->name('store');
});

// Leavers: a checklist per leaver and what they still have to hand back.
Route::prefix('leavers')->name('leavers.')->middleware('can:onboarding.view')->controller(LeaverController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->middleware('can:onboarding.edit')->name('store');
    Route::post('/tasks', 'storeTask')->middleware('can:onboarding.edit')->name('tasks.store');
    Route::delete('/tasks/{task}', 'destroyTask')->whereNumber('task')->middleware('can:onboarding.edit')->name('tasks.destroy');
    Route::get('/{checklist}', 'show')->whereNumber('checklist')->name('show');
    Route::post('/{checklist}/items/{item}', 'toggle')->whereNumber(['checklist', 'item'])->middleware('can:onboarding.edit')->name('toggle');
    Route::put('/{checklist}/exit-interview', 'saveExitInterview')->whereNumber('checklist')->middleware('can:onboarding.edit')->name('exit-interview.save');
    Route::delete('/{checklist}', 'destroy')->whereNumber('checklist')->middleware('can:onboarding.edit')->name('destroy');
});

// Pulse: the anonymous weekly how-was-your-week question.
Route::prefix('pulse')->name('pulse.')->middleware('can:pulse.view')->controller(PulseController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->name('store');
});

// Thanks: public thank-yous between colleagues.
Route::prefix('thanks')->name('thanks.')->middleware('can:thanks.view')->controller(ThanksController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->middleware('can:thanks.create')->name('store');
    Route::delete('/{thanks}', 'destroy')->whereNumber('thanks')->name('destroy');
});

// Suggestion box: ideas, votes and answers.
Route::prefix('suggestions')->name('suggestions.')->middleware('can:suggestions.view')->controller(SuggestionController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->middleware('can:suggestions.create')->name('store');
    Route::post('/{suggestion}/vote', 'vote')->whereNumber('suggestion')->middleware('can:suggestions.create')->name('vote');
    Route::post('/{suggestion}/respond', 'respond')->whereNumber('suggestion')->middleware('can:suggestions.edit')->name('respond');
    Route::delete('/{suggestion}', 'destroy')->whereNumber('suggestion')->middleware('can:suggestions.edit')->name('destroy');
});

// Petty cash: tins, what was spent, top-ups and cash counts.
Route::prefix('petty-cash')->name('petty-cash.')->middleware('can:petty_cash.view')->controller(PettyCashController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->middleware('can:petty_cash.edit')->name('store');
    Route::get('/{tin}', 'show')->whereNumber('tin')->name('show');
    Route::patch('/{tin}', 'update')->whereNumber('tin')->middleware('can:petty_cash.edit')->name('update');
    Route::delete('/{tin}', 'destroy')->whereNumber('tin')->middleware('can:petty_cash.edit')->name('destroy');
    Route::post('/{tin}/spend', 'spend')->whereNumber('tin')->middleware('can:petty_cash.edit')->name('spend');
    Route::post('/{tin}/top-up', 'topUp')->whereNumber('tin')->middleware('can:petty_cash.edit')->name('top-up');
    Route::post('/{tin}/count', 'count')->whereNumber('tin')->middleware('can:petty_cash.edit')->name('count');
});

// Desks: hot desks booked by the day.
Route::prefix('desks')->name('desks.')->middleware('can:desks.view')->controller(DeskController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->middleware('can:desks.edit')->name('store');
    Route::post('/{desk}/book', 'book')->whereNumber('desk')->middleware('can:desks.book')->name('book');
    Route::post('/{desk}/toggle', 'toggle')->whereNumber('desk')->middleware('can:desks.edit')->name('toggle');
    Route::get('/{desk}/here', 'here')->whereNumber('desk')->name('here');
    Route::post('/bookings/{booking}/check-in', 'checkIn')->whereNumber('booking')->name('check-in');
    Route::put('/release', 'saveRelease')->middleware('can:desks.edit')->name('release');
    Route::delete('/bookings/{booking}', 'cancel')->whereNumber('booking')->name('cancel');
});

// Floor plans: desks and rooms on a map of each floor, to book from.
Route::prefix('floor-plans')->name('floor-plans.')->middleware('can:desks.view')->controller(FloorPlanController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->middleware('can:desks.edit')->name('store');
    Route::get('/{floorPlan}', 'show')->whereNumber('floorPlan')->name('show');
    Route::post('/{floorPlan}/place', 'place')->whereNumber('floorPlan')->middleware('can:desks.edit')->name('place');
    Route::delete('/{floorPlan}', 'destroy')->whereNumber('floorPlan')->middleware('can:desks.edit')->name('destroy');
});

// Lockers: banks of lockers and who has each one.
Route::prefix('lockers')->name('lockers.')->middleware('can:lockers.view')->controller(LockerController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'storeBank')->middleware('can:lockers.edit')->name('banks.store');
    Route::get('/{bank}', 'show')->whereNumber('bank')->name('show');
    Route::delete('/{bank}', 'destroyBank')->whereNumber('bank')->middleware('can:lockers.edit')->name('banks.destroy');
    Route::post('/locker/{locker}/assign', 'assign')->whereNumber('locker')->middleware('can:lockers.edit')->name('assign');
    Route::post('/locker/{locker}/release', 'release')->whereNumber('locker')->middleware('can:lockers.edit')->name('release');
    Route::post('/locker/{locker}/repair', 'repair')->whereNumber('locker')->middleware('can:lockers.edit')->name('repair');
});

// First aid: treatments (health data, first aid permission only) and monthly kit checks.
Route::prefix('first-aid')->name('first-aid.')->middleware('can:first_aid.view')->controller(FirstAidController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/treatments', 'storeTreatment')->middleware('can:first_aid.create')->name('treatments.store');
    Route::delete('/treatments/{treatment}', 'destroyTreatment')->whereNumber('treatment')->middleware('can:first_aid.edit')->name('treatments.destroy');
    Route::post('/kits', 'storeKit')->middleware('can:first_aid.edit')->name('kits.store');
    Route::post('/kits/{kit}/check', 'checkKit')->whereNumber('kit')->middleware('can:first_aid.edit')->name('kits.check');
    Route::delete('/kits/{kit}', 'destroyKit')->whereNumber('kit')->middleware('can:first_aid.edit')->name('kits.destroy');
});

// Hazardous substances (COSHH): hazards, storage, handling and reviews.
Route::prefix('substances')->name('substances.')->middleware('can:substances.view')->controller(SubstanceController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/create', 'create')->middleware('can:substances.create')->name('create');
    Route::post('/', 'store')->middleware('can:substances.create')->name('store');
    Route::prefix('{substance}')->whereNumber('substance')->group(function () {
        Route::get('/', 'show')->name('show');
        Route::get('/edit', 'edit')->middleware('can:substances.edit')->name('edit');
        Route::put('/', 'update')->middleware('can:substances.edit')->name('update');
        Route::post('/reviewed', 'reviewed')->middleware('can:substances.edit')->name('reviewed');
        Route::post('/archive', 'archive')->middleware('can:substances.edit')->name('archive');
        Route::delete('/', 'destroy')->middleware('can:substances.delete')->name('destroy');
    });
});

// Mailroom: deliveries for people, and who collected them. Anyone sees their own post.
Route::get('/mailroom/mine', [MailroomController::class, 'mine'])->name('mailroom.mine');
Route::prefix('mailroom')->name('mailroom.')->middleware('can:mailroom.view')->controller(MailroomController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->middleware('can:mailroom.create')->name('store');
    Route::post('/{parcel}/collect', 'collect')->whereNumber('parcel')->middleware('can:mailroom.edit')->name('collect');
    Route::delete('/{parcel}', 'destroy')->whereNumber('parcel')->middleware('can:mailroom.edit')->name('destroy');
});

// Mileage: business journeys claimed as expenses at the HMRC rates.
Route::prefix('mileage')->name('mileage.')->middleware('can:expenses.view')->controller(MileageController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->middleware('can:expenses.create')->name('store');
});

// Expenses: claims with receipts, decisions in the Approvals inbox, and monthly totals.
Route::prefix('expenses')->name('expenses.')->middleware('can:expenses.view')->controller(ExpenseController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->middleware('can:expenses.create')->name('store');
    Route::get('/totals', 'totals')->middleware('can:expenses.approve')->name('totals');
    Route::get('/totals/export', 'exportTotals')->middleware('can:expenses.approve')->name('totals.export');
    Route::get('/{claim}', 'show')->whereNumber('claim')->name('show');
    Route::post('/{claim}/cancel', 'cancel')->whereNumber('claim')->name('cancel');
    Route::post('/{claim}/decide', 'decide')->whereNumber('claim')->middleware('can:expenses.approve')->name('decide');
});

// Sickness absence: the last year of sick leave and Bradford scores.
Route::prefix('sickness')->name('sickness.')->middleware('can:sickness.view')->controller(SicknessController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/{person}', 'show')->whereNumber('person')->name('show');
});

// Timesheets: hours for each week, sent to the manager to approve.
Route::prefix('timesheets')->name('timesheets.')->middleware('can:timesheets.view')->controller(TimesheetController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::put('/weeks/{week}', 'save')->where('week', '\d{4}-\d{2}-\d{2}')->middleware('can:timesheets.create')->name('save');
    Route::get('/{timesheet}', 'show')->whereNumber('timesheet')->name('show');
    Route::post('/{timesheet}/decision', 'decide')->whereNumber('timesheet')->name('decide');
});

// Overtime: claims, decisions in the Approvals inbox, and monthly totals.
Route::prefix('overtime')->name('overtime.')->middleware('can:overtime.view')->controller(OvertimeController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->middleware('can:overtime.create')->name('store');
    Route::get('/totals', 'totals')->middleware('can:overtime.approve')->name('totals');
    Route::get('/totals/export', 'exportTotals')->middleware('can:overtime.approve')->name('totals.export');
    Route::post('/{claim}/cancel', 'cancel')->whereNumber('claim')->name('cancel');
    Route::post('/{claim}/decide', 'decide')->whereNumber('claim')->middleware('can:overtime.approve')->name('decide');
});

// DSE: workstation self-assessments and their review.
Route::prefix('dse')->name('dse.')->middleware('can:dse.view')->controller(DseController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->middleware('can:dse.create')->name('store');
    Route::post('/{assessment}/review', 'review')->whereNumber('assessment')->middleware('can:dse.edit')->name('review');
});

// In/out board: where everyone is today.
Route::prefix('in-out')->name('whereabouts.')->middleware('can:whereabouts.view')->controller(WhereaboutsController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::put('/', 'update')->name('update');
    Route::delete('/', 'clear')->name('clear');
});

// Toolbox talks: short safety talks and who heard them.
Route::prefix('toolbox-talks')->name('toolbox-talks.')->middleware('can:toolbox_talks.view')->controller(ToolboxTalkController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/create', 'create')->middleware('can:toolbox_talks.create')->name('create');
    Route::post('/', 'store')->middleware('can:toolbox_talks.create')->name('store');
    Route::get('/{talk}', 'show')->whereNumber('talk')->name('show');
    Route::delete('/{talk}', 'destroy')->whereNumber('talk')->name('destroy');
});

// Training quizzes: anyone can take one; passing records the course.
Route::prefix('quizzes')->name('quizzes.')->controller(TrainingQuizController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/{course}', 'show')->whereNumber('course')->name('show');
    Route::post('/{course}', 'submit')->whereNumber('course')->middleware('throttle:10,1')->name('submit');
});

// Training requests: anyone asks, their manager decides, training administrators book.
Route::prefix('training-requests')->name('training-requests.')->middleware('can:training_requests.view')->controller(TrainingRequestController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->middleware('can:training_requests.create')->name('store');
    Route::prefix('/{trainingRequest}')->whereNumber('trainingRequest')->group(function () {
        Route::get('/', 'show')->name('show');
        Route::post('/decision', 'decide')->name('decide');
        Route::post('/booking', 'book')->middleware('can:training_requests.manage')->name('book');
        Route::post('/attended', 'complete')->middleware('can:training_requests.manage')->name('complete');
        Route::post('/cancel', 'cancel')->name('cancel');
    });
});

// Training: courses, who completed them and which certificates run out.
Route::prefix('training')->name('training.')->middleware('can:training.view')->controller(TrainingController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/courses', 'storeCourse')->middleware('can:training.edit')->name('courses.store');
    Route::put('/courses/{course}', 'updateCourse')->whereNumber('course')->middleware('can:training.edit')->name('courses.update');
    Route::delete('/courses/{course}', 'destroyCourse')->whereNumber('course')->middleware('can:training.delete')->name('courses.destroy');
    Route::get('/courses/{course}/quiz', [TrainingQuizController::class, 'edit'])->whereNumber('course')->middleware('can:training.edit')->name('quiz.edit');
    Route::put('/courses/{course}/quiz', [TrainingQuizController::class, 'update'])->whereNumber('course')->middleware('can:training.edit')->name('quiz.update');
    Route::post('/records', 'storeRecord')->middleware('can:training.create')->name('records.store');
    Route::delete('/records/{record}', 'destroyRecord')->whereNumber('record')->middleware('can:training.delete')->name('records.destroy');
});
