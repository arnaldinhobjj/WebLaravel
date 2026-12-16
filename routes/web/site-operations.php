<?php

use App\Http\Controllers\AlarmController;
use App\Http\Controllers\CctvController;
use App\Http\Controllers\ContractorVisitController;
use App\Http\Controllers\CourierController;
use App\Http\Controllers\CustomerReturnController;
use App\Http\Controllers\DeliveryDiscrepancyController;
use App\Http\Controllers\EquipmentCalibrationController;
use App\Http\Controllers\EquipmentController;
use App\Http\Controllers\EvChargingController;
use App\Http\Controllers\FuelFillUpController;
use App\Http\Controllers\LockupController;
use App\Http\Controllers\PackagingController;
use App\Http\Controllers\ParkingPermitController;
use App\Http\Controllers\PatrolController;
use App\Http\Controllers\PenaltyChargeController;
use App\Http\Controllers\PoolVehicleController;
use App\Http\Controllers\RollCallController;
use App\Http\Controllers\RoomController;
use App\Http\Controllers\RoomDisplayController;
use App\Http\Controllers\SupplierReturnController;
use App\Http\Controllers\TeamController;
use App\Http\Controllers\VehicleCheckController;
use App\Http\Controllers\VehicleController;
use App\Http\Controllers\YardController;
use Illuminate\Support\Facades\Route;

// Pool vehicles: booking the fleet vehicles nobody drives regularly.
Route::prefix('pool-vehicles')->name('pool-vehicles.')->middleware('can:fleet.book')->controller(PoolVehicleController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->name('store');
    Route::delete('/{booking}', 'destroy')->whereNumber('booking')->name('destroy');
});

// Fleet: company vehicles, MOT and service dates, mileage.
Route::prefix('fleet')->name('fleet.')->middleware('can:fleet.view')->controller(VehicleController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/create', 'create')->middleware('can:fleet.create')->name('create');
    Route::post('/', 'store')->middleware('can:fleet.create')->name('store');
    Route::prefix('{vehicle}')->whereNumber('vehicle')->group(function () {
        Route::get('/', 'show')->name('show');
        Route::get('/edit', 'edit')->middleware('can:fleet.edit')->name('edit');
        Route::put('/', 'update')->middleware('can:fleet.edit')->name('update');
        Route::delete('/', 'destroy')->middleware('can:fleet.delete')->name('destroy');
        Route::post('/readings', 'storeReading')->middleware('can:fleet.edit')->name('readings.store');
        Route::get('/check', [VehicleCheckController::class, 'create'])->middleware('can:fleet.check')->name('checks.create');
        Route::post('/checks', [VehicleCheckController::class, 'store'])->middleware('can:fleet.check')->name('checks.store');
        Route::post('/fuel', [FuelFillUpController::class, 'store'])->middleware('can:fleet.check')->name('fuel.store');
        Route::delete('/fuel/{fillUp}', [FuelFillUpController::class, 'destroy'])->whereNumber('fillUp')->name('fuel.destroy');
    });
});

// Parking: permits for vehicles, by registration, holder and car park.
Route::prefix('parking')->name('parking.')->middleware('can:parking.view')->controller(ParkingPermitController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/create', 'create')->middleware('can:parking.create')->name('create');
    Route::post('/', 'store')->middleware('can:parking.create')->name('store');
    Route::get('/{permit}/edit', 'edit')->whereNumber('permit')->middleware('can:parking.edit')->name('edit');
    Route::put('/{permit}', 'update')->whereNumber('permit')->middleware('can:parking.edit')->name('update');
    Route::post('/{permit}/revoke', 'revoke')->whereNumber('permit')->middleware('can:parking.edit')->name('revoke');
});

Route::prefix('rooms')->name('rooms.')->middleware('can:rooms.view')->controller(RoomController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/book', 'book')->middleware('can:rooms.book')->name('book');
    Route::post('/bookings', 'storeBooking')->middleware('can:rooms.book')->name('bookings.store');
    Route::delete('/bookings/{booking}', 'destroyBooking')->whereNumber('booking')->name('bookings.destroy');
    Route::get('/create', 'create')->middleware('can:rooms.create')->name('create');
    Route::post('/', 'store')->middleware('can:rooms.create')->name('store');
    Route::get('/{room}/edit', 'edit')->whereNumber('room')->middleware('can:rooms.edit')->name('edit');
    Route::put('/{room}', 'update')->whereNumber('room')->middleware('can:rooms.edit')->name('update');
    Route::delete('/{room}', 'destroy')->whereNumber('room')->middleware('can:rooms.delete')->name('destroy');
    Route::post('/{room}/display', [RoomDisplayController::class, 'setUp'])->whereNumber('room')->middleware('can:rooms.edit')->name('display.set-up');
    Route::delete('/{room}/display', [RoomDisplayController::class, 'turnOff'])->whereNumber('room')->middleware('can:rooms.edit')->name('display.turn-off');
});

Route::prefix('equipment')->name('equipment.')->middleware('can:equipment.view')->controller(EquipmentController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/create', 'create')->middleware('can:equipment.create')->name('create');
    Route::post('/', 'store')->middleware('can:equipment.create')->name('store');
    Route::prefix('{equipment}')->whereNumber('equipment')->group(function () {
        Route::get('/', 'show')->name('show');
        Route::get('/edit', 'edit')->middleware('can:equipment.edit')->name('edit');
        Route::put('/', 'update')->middleware('can:equipment.edit')->name('update');
        Route::delete('/', 'destroy')->middleware('can:equipment.delete')->name('destroy');
        Route::post('/lend', 'lend')->middleware('can:equipment.lend')->name('lend');
        Route::post('/take-back', 'takeBack')->middleware('can:equipment.lend')->name('take-back');
        Route::post('/calibrations', [EquipmentCalibrationController::class, 'store'])->middleware('can:equipment.edit')->name('calibrations.store');
    });
});

// Teams: across departments, with who is on shift and training gaps. A team's lead may change its members.
Route::prefix('teams')->name('teams.')->middleware('can:teams.view')->controller(TeamController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/create', 'create')->middleware('can:teams.create')->name('create');
    Route::post('/', 'store')->middleware('can:teams.create')->name('store');
    Route::prefix('{team}')->whereNumber('team')->group(function () {
        Route::get('/', 'show')->name('show');
        Route::get('/edit', 'edit')->name('edit');
        Route::put('/', 'update')->name('update');
        Route::delete('/', 'destroy')->middleware('can:teams.delete')->name('destroy');
    });
});

// Patrols: routes of checkpoints, walking them, and what each patrol found.
Route::prefix('patrols')->name('patrols.')->middleware('can:patrols.view')->controller(PatrolController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/routes/create', 'createRoute')->middleware('can:patrols.edit')->name('routes.create');
    Route::post('/routes', 'storeRoute')->middleware('can:patrols.edit')->name('routes.store');
    Route::prefix('routes/{patrolRoute}')->whereNumber('patrolRoute')->group(function () {
        Route::get('/', 'showRoute')->name('routes.show');
        Route::get('/edit', 'editRoute')->middleware('can:patrols.edit')->name('routes.edit');
        Route::put('/', 'updateRoute')->middleware('can:patrols.edit')->name('routes.update');
        Route::delete('/', 'destroyRoute')->middleware('can:patrols.delete')->name('routes.destroy');
        Route::post('/start', 'start')->middleware('can:patrols.create')->name('start');
    });
    Route::get('/{patrol}', 'show')->whereNumber('patrol')->name('show');
    Route::post('/{patrol}/check', 'check')->whereNumber('patrol')->name('check');
    Route::post('/{patrol}/finish', 'finish')->whereNumber('patrol')->name('finish');
});

// Lock-up checks: what to check when locking each building up, and each lock-up.
Route::prefix('lock-up')->name('lock-up.')->middleware('can:lockups.view')->controller(LockupController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/checklist', 'checklist')->middleware('can:lockups.edit')->name('checklist');
    Route::put('/checklist', 'saveChecklist')->middleware('can:lockups.edit')->name('checklist.save');
    Route::get('/{building}/check', 'create')->whereNumber('building')->middleware('can:lockups.create')->name('create');
    Route::post('/{building}/check', 'store')->whereNumber('building')->middleware('can:lockups.create')->name('store');
    Route::get('/checks/{lockupCheck}', 'show')->whereNumber('lockupCheck')->name('show');
});

// Alarm activations: each time an intruder alarm went off, why, and who attended.
Route::prefix('alarms')->name('alarms.')->middleware('can:alarms.view')->controller(AlarmController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/create', 'create')->middleware('can:alarms.create')->name('create');
    Route::post('/', 'store')->middleware('can:alarms.create')->name('store');
    Route::get('/{alarmActivation}/edit', 'edit')->whereNumber('alarmActivation')->name('edit');
    Route::put('/{alarmActivation}', 'update')->whereNumber('alarmActivation')->name('update');
});

// CCTV requests: asking for footage, deciding, releasing and deleting the copy.
Route::prefix('cctv')->name('cctv.')->middleware('can:cctv.view')->controller(CctvController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/create', 'create')->middleware('can:cctv.create')->name('create');
    Route::post('/', 'store')->middleware('can:cctv.create')->name('store');
    Route::prefix('{cctvRequest}')->whereNumber('cctvRequest')->group(function () {
        Route::get('/', 'show')->name('show');
        Route::post('/decide', 'decide')->middleware('can:cctv.manage')->name('decide');
        Route::post('/release', 'release')->middleware('can:cctv.manage')->name('release');
        Route::post('/copy-deleted', 'deleteCopy')->middleware('can:cctv.manage')->name('delete-copy');
    });
});

// Contractors on site: signing them in and out once their paperwork is checked.
Route::prefix('contractors')->name('contractors.')->middleware('can:contractors.view')->controller(ContractorVisitController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/sign-in', 'create')->middleware('can:contractors.create')->name('create');
    Route::post('/', 'store')->middleware('can:contractors.create')->name('store');
    Route::put('/documents', 'saveDocuments')->middleware('can:contractors.edit')->name('documents');
    Route::prefix('{contractorVisit}')->whereNumber('contractorVisit')->group(function () {
        Route::post('/sign-out', 'signOut')->middleware('can:contractors.create')->name('sign-out');
        Route::get('/edit', 'edit')->middleware('can:contractors.edit')->name('edit');
        Route::put('/', 'update')->middleware('can:contractors.edit')->name('update');
    });
});

// Fire roll call: everyone who may be on site, ticked off at the assembly point.
Route::prefix('roll-call')->name('roll-call.')->middleware('can:roll_call.view')->controller(RollCallController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->middleware('can:roll_call.create')->name('store');
    Route::get('/sheet', 'sheet')->middleware('can:roll_call.create')->name('sheet');
    Route::prefix('{rollCall}')->whereNumber('rollCall')->group(function () {
        Route::get('/', 'show')->name('show');
        Route::get('/print', 'print')->name('print');
        Route::post('/entries/{entry}', 'mark')->whereNumber('entry')->middleware('can:roll_call.create')->name('mark');
        Route::post('/add', 'add')->middleware('can:roll_call.create')->name('add');
        Route::post('/finish', 'finish')->middleware('can:roll_call.create')->name('finish');
    });
});

// EV charging: booking the car park's chargers in fair slots.
Route::prefix('ev-charging')->name('ev-charging.')->middleware('can:ev_charging.view')->controller(EvChargingController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->middleware('can:ev_charging.create')->name('store');
    Route::delete('/bookings/{evChargerBooking}', 'destroy')->whereNumber('evChargerBooking')->name('destroy');
    Route::post('/chargers', 'storeCharger')->middleware('can:ev_charging.edit')->name('chargers.store');
    Route::post('/chargers/{evCharger}/toggle', 'toggleCharger')->whereNumber('evCharger')->middleware('can:ev_charging.edit')->name('chargers.toggle');
});

// Penalty charges: parking tickets and fines for company vehicles.
Route::prefix('penalty-charges')->name('penalty-charges.')->middleware('can:penalty_charges.view')->controller(PenaltyChargeController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/create', 'create')->middleware('can:penalty_charges.create')->name('create');
    Route::post('/', 'store')->middleware('can:penalty_charges.create')->name('store');
    Route::get('/{penaltyCharge}/edit', 'edit')->whereNumber('penaltyCharge')->middleware('can:penalty_charges.edit')->name('edit');
    Route::put('/{penaltyCharge}', 'update')->whereNumber('penaltyCharge')->middleware('can:penalty_charges.edit')->name('update');
});

// Delivery discrepancies: goods that arrived short, over, damaged or wrong.
Route::prefix('discrepancies')->name('discrepancies.')->middleware('can:discrepancies.view')->controller(DeliveryDiscrepancyController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/create', 'create')->middleware('can:discrepancies.create')->name('create');
    Route::post('/', 'store')->middleware('can:discrepancies.create')->name('store');
    Route::get('/{discrepancy}/edit', 'edit')->whereNumber('discrepancy')->middleware('can:discrepancies.edit')->name('edit');
    Route::put('/{discrepancy}', 'update')->whereNumber('discrepancy')->middleware('can:discrepancies.edit')->name('update');
});

// Returns to supplier: authorised, sent back and credited.
Route::prefix('supplier-returns')->name('supplier-returns.')->middleware('can:supplier_returns.view')->controller(SupplierReturnController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/create', 'create')->middleware('can:supplier_returns.create')->name('create');
    Route::post('/', 'store')->middleware('can:supplier_returns.create')->name('store');
    Route::prefix('{supplierReturn}')->whereNumber('supplierReturn')->group(function () {
        Route::get('/', 'show')->name('show');
        Route::post('/authorise', 'authorise')->middleware('can:supplier_returns.edit')->name('authorise');
        Route::post('/send', 'send')->middleware('can:supplier_returns.edit')->name('send');
        Route::post('/close', 'close')->middleware('can:supplier_returns.edit')->name('close');
    });
});

// Returnable packaging: pallets, cages and crates in and out, and who holds whose.
Route::prefix('packaging')->name('packaging.')->middleware('can:packaging.view')->controller(PackagingController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->middleware('can:packaging.create')->name('store');
    Route::post('/types', 'storeType')->middleware('can:packaging.edit')->name('types.store');
    Route::post('/types/{packagingType}/toggle', 'toggleType')->whereNumber('packagingType')->middleware('can:packaging.edit')->name('types.toggle');
});

// Couriers: parcels going out, asked for by anyone and booked by the mailroom.
Route::prefix('couriers')->name('couriers.')->middleware('can:couriers.view')->controller(CourierController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/create', 'create')->middleware('can:couriers.create')->name('create');
    Route::post('/', 'store')->middleware('can:couriers.create')->name('store');
    Route::prefix('{booking}')->whereNumber('booking')->group(function () {
        Route::get('/', 'show')->name('show');
        Route::post('/book', 'book')->middleware('can:couriers.edit')->name('book');
        Route::post('/progress', 'progress')->middleware('can:couriers.edit')->name('progress');
        Route::post('/cancel', 'cancel')->name('cancel');
    });
});

// Yard: trailers checked in at the gate, onto the docks and out again.
Route::prefix('yard')->name('yard.')->middleware('can:yard.view')->controller(YardController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->middleware('can:yard.create')->name('store');
    Route::put('/{trailer}', 'update')->whereNumber('trailer')->middleware('can:yard.edit')->name('update');
    Route::post('/{trailer}/depart', 'depart')->whereNumber('trailer')->middleware('can:yard.create')->name('depart');
});

// Customer returns: goods sent back by customers, inspected and settled.
Route::prefix('customer-returns')->name('customer-returns.')->middleware('can:customer_returns.view')->controller(CustomerReturnController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/create', 'create')->middleware('can:customer_returns.create')->name('create');
    Route::post('/', 'store')->middleware('can:customer_returns.create')->name('store');
    Route::prefix('{return}')->whereNumber('return')->group(function () {
        Route::get('/', 'show')->name('show');
        Route::post('/receive', 'receive')->middleware('can:customer_returns.edit')->name('receive');
        Route::post('/settle', 'settle')->middleware('can:customer_returns.edit')->name('settle');
        Route::post('/cancel', 'cancel')->middleware('can:customer_returns.edit')->name('cancel');
    });
});
