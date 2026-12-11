<?php

use App\Http\Controllers\AccessController;
use App\Http\Controllers\AccessReviewController;
use App\Http\Controllers\AuditController;
use App\Http\Controllers\BackupController;
use App\Http\Controllers\ChangeRequestController;
use App\Http\Controllers\CompanyCardController;
use App\Http\Controllers\ComplaintController;
use App\Http\Controllers\ContinuityPlanController;
use App\Http\Controllers\DataBreachController;
use App\Http\Controllers\DataRequestController;
use App\Http\Controllers\FgasController;
use App\Http\Controllers\GiftController;
use App\Http\Controllers\InsuranceController;
use App\Http\Controllers\InterestController;
use App\Http\Controllers\ItRenewalController;
use App\Http\Controllers\LegalRegisterController;
use App\Http\Controllers\PressureSystemController;
use App\Http\Controllers\PurchaseRequestController;
use App\Http\Controllers\RetentionController;
use App\Http\Controllers\ServiceOutageController;
use App\Http\Controllers\SoftwareSubscriptionController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\UtilityController;
use App\Http\Controllers\WhistleblowingController;
use Illuminate\Support\Facades\Route;

// Purchase requests: anyone asks for something to be bought; purchasing order it or decline it.
Route::prefix('purchase-requests')->name('purchase-requests.')->middleware('can:purchase_requests.view')->controller(PurchaseRequestController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->middleware('can:purchase_requests.create')->name('store');
    Route::prefix('{purchaseRequest}')->whereNumber('purchaseRequest')->group(function () {
        Route::get('/', 'show')->name('show');
        Route::post('/order', 'order')->middleware('can:purchase_requests.manage')->name('order');
        Route::post('/decline', 'decline')->middleware('can:purchase_requests.manage')->name('decline');
        Route::post('/withdraw', 'withdraw')->name('withdraw');
    });
});

// Gifts and hospitality: everyone declares, managers decide on the bigger ones.
Route::prefix('gifts')->name('gifts.')->middleware('can:gifts.view')->controller(GiftController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->middleware('can:gifts.create')->name('store');
    Route::prefix('{gift}')->whereNumber('gift')->group(function () {
        Route::get('/', 'show')->name('show');
        Route::post('/decide', 'decide')->middleware('can:gifts.manage')->name('decide');
        Route::post('/given-back', 'giveBack')->name('give-back');
        Route::post('/withdraw', 'withdraw')->name('withdraw');
    });
});

// Declarations of interest: everyone declares and confirms yearly; managers review.
Route::prefix('interests')->name('interests.')->middleware('can:interests.view')->controller(InterestController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->middleware('can:interests.create')->name('store');
    Route::post('/confirm', 'confirm')->middleware('can:interests.create')->name('confirm');
    Route::prefix('{interestDeclaration}')->whereNumber('interestDeclaration')->group(function () {
        Route::post('/end', 'end')->name('end');
        Route::post('/review', 'review')->middleware('can:interests.manage')->name('review');
    });
});

// Data requests: logged on arrival, answered within a month of it or of proof of identity.
Route::prefix('data-requests')->name('data-requests.')->middleware('can:data_requests.view')->controller(DataRequestController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->middleware('can:data_requests.create')->name('store');
    Route::prefix('{dataRequest}')->whereNumber('dataRequest')->group(function () {
        Route::get('/', 'show')->name('show');
        Route::middleware('can:data_requests.edit')->group(function () {
            Route::post('/identity', 'identity')->name('identity');
            Route::post('/extend', 'extend')->name('extend');
            Route::post('/assign', 'assign')->name('assign');
            Route::post('/close', 'close')->name('close');
        });
    });
});

// Data breaches: anyone reports one; those who manage them assess, report and close.
Route::prefix('data-breaches')->name('data-breaches.')->middleware('can:breaches.view')->controller(DataBreachController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->middleware('can:breaches.create')->name('store');
    Route::prefix('{dataBreach}')->whereNumber('dataBreach')->group(function () {
        Route::get('/', 'show')->name('show');
        Route::middleware('can:breaches.manage')->group(function () {
            Route::post('/assess', 'assess')->name('assess');
            Route::post('/contain', 'contain')->name('contain');
            Route::post('/report', 'report')->name('report');
            Route::post('/tell', 'tell')->name('tell');
            Route::post('/close', 'close')->name('close');
        });
    });
});

// Records retention: the schedule, reviewed yearly, and a log of disposals.
Route::prefix('retention')->name('retention.')->middleware('can:retention.view')->controller(RetentionController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/create', 'create')->middleware('can:retention.create')->name('create');
    Route::post('/', 'store')->middleware('can:retention.create')->name('store');
    Route::prefix('{retentionRule}')->whereNumber('retentionRule')->group(function () {
        Route::get('/', 'show')->name('show');
        Route::get('/edit', 'edit')->middleware('can:retention.edit')->name('edit');
        Route::put('/', 'update')->middleware('can:retention.edit')->name('update');
        Route::post('/review', 'review')->middleware('can:retention.edit')->name('review');
        Route::post('/dispose', 'dispose')->name('dispose');
    });
});

// Whistleblowing: concerns raised by name or anonymously, handled in confidence.
Route::prefix('whistleblowing')->name('whistleblowing.')->middleware('can:whistleblowing.view')->controller(WhistleblowingController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->middleware('can:whistleblowing.create')->name('store');
    Route::get('/follow-up', 'followUpForm')->name('follow-up');
    Route::post('/follow-up', 'followUp')->middleware('throttle:10,1')->name('follow-up.open');
    Route::prefix('{whistleblowingReport}')->whereNumber('whistleblowingReport')->group(function () {
        Route::get('/', 'show')->name('show');
        Route::post('/messages', 'message')->name('message');
        Route::middleware('can:whistleblowing.manage')->group(function () {
            Route::post('/acknowledge', 'acknowledge')->name('acknowledge');
            Route::post('/close', 'close')->name('close');
        });
    });
});

// Complaints: acknowledged in two working days, answered in twenty, escalated if not satisfied.
Route::prefix('complaints')->name('complaints.')->middleware('can:complaints.view')->controller(ComplaintController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->middleware('can:complaints.create')->name('store');
    Route::prefix('{complaint}')->whereNumber('complaint')->group(function () {
        Route::get('/', 'show')->name('show');
        Route::middleware('can:complaints.edit')->group(function () {
            Route::post('/acknowledge', 'acknowledge')->name('acknowledge');
            Route::post('/assign', 'assign')->name('assign');
            Route::post('/resolve', 'resolve')->name('resolve');
            Route::post('/escalate', 'escalate')->name('escalate');
        });
    });
});

// Internal audits: the programme, each audit's findings, and closing them.
Route::prefix('audits')->name('audits.')->middleware('can:audits.view')->controller(AuditController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->middleware('can:audits.create')->name('store');
    Route::prefix('{audit}')->whereNumber('audit')->group(function () {
        Route::get('/', 'show')->name('show');
        Route::middleware('can:audits.edit')->group(function () {
            Route::post('/complete', 'complete')->name('complete');
            Route::post('/cancel', 'cancel')->name('cancel');
            Route::post('/findings', 'addFinding')->name('findings.store');
        });
        Route::post('/findings/{finding}/close', 'closeFinding')->whereNumber('finding')->name('findings.close');
    });
});

// Legal register: what applies, how, and regular compliance evaluations.
Route::prefix('legal')->name('legal.')->middleware('can:legal.view')->controller(LegalRegisterController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/create', 'create')->middleware('can:legal.create')->name('create');
    Route::post('/', 'store')->middleware('can:legal.create')->name('store');
    Route::prefix('{legalRequirement}')->whereNumber('legalRequirement')->group(function () {
        Route::get('/', 'show')->name('show');
        Route::get('/edit', 'edit')->middleware('can:legal.edit')->name('edit');
        Route::put('/', 'update')->middleware('can:legal.edit')->name('update');
        Route::post('/evaluate', 'evaluate')->name('evaluate');
    });
});

// Continuity plans: what to do when something big goes wrong, tested regularly.
Route::prefix('continuity')->name('continuity.')->middleware('can:continuity.view')->controller(ContinuityPlanController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/create', 'create')->middleware('can:continuity.create')->name('create');
    Route::post('/', 'store')->middleware('can:continuity.create')->name('store');
    Route::prefix('{continuityPlan}')->whereNumber('continuityPlan')->group(function () {
        Route::get('/', 'show')->name('show');
        Route::get('/edit', 'edit')->middleware('can:continuity.edit')->name('edit');
        Route::put('/', 'update')->middleware('can:continuity.edit')->name('update');
        Route::post('/tests', 'test')->name('test');
    });
});

// Change requests: asked for, approved by someone else and closed with how it went.
Route::prefix('changes')->name('changes.')->middleware('can:changes.view')->controller(ChangeRequestController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->middleware('can:changes.create')->name('store');
    Route::prefix('{changeRequest}')->whereNumber('changeRequest')->group(function () {
        Route::get('/', 'show')->name('show');
        Route::middleware('can:changes.manage')->group(function () {
            Route::post('/approve', 'approve')->name('approve');
            Route::post('/reject', 'reject')->name('reject');
        });
        Route::post('/close', 'close')->name('close');
        Route::post('/cancel', 'cancel')->name('cancel');
    });
});

// Access reviews: reviewers keep, remove or change each account; IT makes the changes.
Route::prefix('access-reviews')->name('access-reviews.')->controller(AccessReviewController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->middleware('can:access_reviews.create')->name('store');
    Route::prefix('{accessReview}')->whereNumber('accessReview')->group(function () {
        Route::get('/', 'show')->name('show');
        Route::post('/decide', 'decide')->name('decide');
        Route::post('/complete', 'complete')->name('complete');
        Route::post('/entries/{entry}/action', 'action')->whereNumber('entry')->middleware('can:access_reviews.edit')->name('action');
    });
});

// Domains and certificates: what runs out when, renewed or retired.
Route::prefix('renewals')->name('renewals.')->middleware('can:renewals.view')->controller(ItRenewalController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->middleware('can:renewals.create')->name('store');
    Route::prefix('{itRenewal}')->whereNumber('itRenewal')->group(function () {
        Route::get('/', 'show')->name('show');
        Route::middleware('can:renewals.edit')->group(function () {
            Route::put('/', 'update')->name('update');
            Route::post('/renew', 'renew')->name('renew');
            Route::post('/retire', 'retire')->name('retire');
        });
    });
});

// Backups: checks that they ran and test restores.
Route::prefix('backups')->name('backups.')->middleware('can:backups.view')->controller(BackupController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->middleware('can:backups.create')->name('store');
    Route::prefix('{backupJob}')->whereNumber('backupJob')->group(function () {
        Route::get('/', 'show')->name('show');
        Route::post('/checks', 'check')->name('check');
        Route::middleware('can:backups.edit')->group(function () {
            Route::put('/', 'update')->name('update');
            Route::post('/retire', 'retire')->name('retire');
        });
    });
});

// Service outages: anyone reports, IT updates and resolves.
Route::prefix('outages')->name('outages.')->middleware('can:outages.view')->controller(ServiceOutageController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->middleware('can:outages.create')->name('store');
    Route::prefix('{serviceOutage}')->whereNumber('serviceOutage')->group(function () {
        Route::get('/', 'show')->name('show');
        Route::middleware('can:outages.manage')->group(function () {
            Route::post('/updates', 'postUpdate')->name('update');
            Route::post('/resolve', 'resolve')->name('resolve');
            Route::post('/dismiss', 'dismiss')->name('dismiss');
        });
    });
});

// F-gas: refrigerant held and leak checks.
Route::prefix('fgas')->name('fgas.')->middleware('can:fgas.view')->controller(FgasController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->middleware('can:fgas.edit')->name('store');
    Route::prefix('{fgasUnit}')->whereNumber('fgasUnit')->group(function () {
        Route::get('/', 'show')->name('show');
        Route::middleware('can:fgas.edit')->group(function () {
            Route::put('/', 'update')->name('update');
            Route::post('/retire', 'retire')->name('retire');
            Route::post('/checks', 'storeCheck')->name('checks.store');
        });
    });
});

// Pressure systems: written schemes and examinations.
Route::prefix('pressure')->name('pressure.')->middleware('can:pressure.view')->controller(PressureSystemController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->middleware('can:pressure.edit')->name('store');
    Route::prefix('{pressureSystem}')->whereNumber('pressureSystem')->group(function () {
        Route::get('/', 'show')->name('show');
        Route::middleware('can:pressure.edit')->group(function () {
            Route::put('/', 'update')->name('update');
            Route::post('/retire', 'retire')->name('retire');
            Route::post('/examinations', 'storeExamination')->name('examinations.store');
            Route::post('/examinations/{examination}/repaired', 'repaired')->whereNumber('examination')->scopeBindings()->name('repaired');
        });
    });
});

// Company cards: statement lines explained by the holder, approved or queried by finance.
Route::prefix('company-cards')->name('company-cards.')->middleware('can:card_transactions.view')->controller(CompanyCardController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'storeCard')->middleware('can:card_transactions.manage')->name('store');
    Route::post('/{card}/toggle', 'toggleCard')->whereNumber('card')->middleware('can:card_transactions.manage')->name('toggle');
    Route::post('/lines', 'storeLines')->middleware('can:card_transactions.manage')->name('lines.store');
    Route::prefix('lines/{transaction}')->whereNumber('transaction')->name('lines.')->group(function () {
        Route::get('/', 'show')->name('show');
        Route::post('/explain', 'explain')->name('explain');
        Route::post('/decide', 'decide')->middleware('can:card_transactions.manage')->name('decide');
    });
});

// Software subscriptions: costs, licences in use and renewal dates.
Route::prefix('subscriptions')->name('subscriptions.')->middleware('can:subscriptions.view')->controller(SoftwareSubscriptionController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/create', 'create')->middleware('can:subscriptions.create')->name('create');
    Route::post('/', 'store')->middleware('can:subscriptions.create')->name('store');
    Route::prefix('{subscription}')->whereNumber('subscription')->group(function () {
        Route::get('/edit', 'edit')->middleware('can:subscriptions.edit')->name('edit');
        Route::put('/', 'update')->middleware('can:subscriptions.edit')->name('update');
        Route::post('/renew', 'renew')->middleware('can:subscriptions.edit')->name('renew');
        Route::post('/cancel', 'cancel')->middleware('can:subscriptions.edit')->name('cancel');
        Route::delete('/', 'destroy')->middleware('can:subscriptions.delete')->name('destroy');
    });
});

// Insurance: policies, renewals and claims.
Route::prefix('insurance')->name('insurance.')->middleware('can:insurance.view')->controller(InsuranceController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/create', 'create')->middleware('can:insurance.create')->name('create');
    Route::post('/', 'store')->middleware('can:insurance.create')->name('store');
    Route::post('/claims/{claim}', 'updateClaim')->whereNumber('claim')->middleware('can:insurance.edit')->name('claims.update');
    Route::prefix('{policy}')->whereNumber('policy')->group(function () {
        Route::get('/', 'show')->name('show');
        Route::get('/edit', 'edit')->middleware('can:insurance.edit')->name('edit');
        Route::put('/', 'update')->middleware('can:insurance.edit')->name('update');
        Route::post('/renew', 'renew')->middleware('can:insurance.edit')->name('renew');
        Route::post('/claims', 'storeClaim')->middleware('can:insurance.edit')->name('claims.store');
        Route::delete('/', 'destroy')->middleware('can:insurance.delete')->name('destroy');
    });
});

// Access control: badges, keys and fobs, what they open and whether they came back.
Route::prefix('access')->name('access.')->middleware('can:access.view')->controller(AccessController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/create', 'create')->middleware('can:access.create')->name('create');
    Route::post('/', 'store')->middleware('can:access.create')->name('store');
    Route::prefix('{credential}')->whereNumber('credential')->group(function () {
        Route::get('/edit', 'edit')->middleware('can:access.edit')->name('edit');
        Route::put('/', 'update')->middleware('can:access.edit')->name('update');
        Route::post('/close', 'close')->middleware('can:access.edit')->name('close');
        Route::delete('/', 'destroy')->middleware('can:access.delete')->name('destroy');
    });
});

// Utilities: meters, readings and the use between them.
Route::prefix('utilities')->name('utilities.')->middleware('can:utilities.view')->controller(UtilityController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/export', 'export')->name('export');
    Route::get('/meters/create', 'create')->middleware('can:utilities.edit')->name('create');
    Route::post('/meters', 'store')->middleware('can:utilities.edit')->name('store');
    Route::prefix('meters/{meter}')->whereNumber('meter')->group(function () {
        Route::get('/', 'show')->name('show');
        Route::get('/edit', 'edit')->middleware('can:utilities.edit')->name('edit');
        Route::put('/', 'update')->middleware('can:utilities.edit')->name('update');
        Route::delete('/', 'destroy')->middleware('can:utilities.delete')->name('destroy');
        Route::post('/readings', 'storeReading')->middleware('can:utilities.create')->name('readings.store');
        Route::delete('/readings/{reading}', 'destroyReading')->whereNumber('reading')->middleware('can:utilities.delete')->name('readings.destroy');
    });
});

// Suppliers: who Fort Vale buys from, and whether they may still be ordered from.
Route::prefix('suppliers')->name('suppliers.')->middleware('can:suppliers.view')->controller(SupplierController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/create', 'create')->middleware('can:suppliers.create')->name('create');
    Route::post('/', 'store')->middleware('can:suppliers.create')->name('store');
    Route::prefix('{supplier}')->whereNumber('supplier')->group(function () {
        Route::get('/', 'show')->name('show');
        Route::get('/edit', 'edit')->middleware('can:suppliers.edit')->name('edit');
        Route::put('/', 'update')->middleware('can:suppliers.edit')->name('update');
        Route::delete('/', 'destroy')->middleware('can:suppliers.delete')->name('destroy');
        Route::post('/ratings', 'rate')->middleware('can:suppliers.rate')->name('rate');
        Route::post('/certificates', 'storeCertificate')->middleware('can:suppliers.edit')->name('certificates.store');
        Route::delete('/certificates/{certificate}', 'destroyCertificate')->whereNumber('certificate')->middleware('can:suppliers.edit')->name('certificates.destroy');
        Route::delete('/ratings/{rating}', 'destroyRating')->whereNumber('rating')->middleware('can:suppliers.rate')->name('ratings.destroy');
    });
});
