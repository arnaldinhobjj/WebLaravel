<?php

use App\Http\Controllers\BudgetController;
use App\Http\Controllers\ContractController;
use App\Http\Controllers\DockController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\PurchaseOrderController;
use App\Http\Controllers\ReorderController;
use App\Http\Controllers\ShipmentController;
use App\Http\Controllers\StockBatchController;
use App\Http\Controllers\StockController;
use App\Http\Controllers\StocktakeController;
use App\Http\Controllers\SupplyRequestController;
use App\Http\Controllers\WarehouseController;
use App\Models\Invoice;
use App\Models\PurchaseOrder;
use Illuminate\Support\Facades\Route;

// Docks: hauliers' slots on the loading docks.
Route::prefix('docks')->name('docks.')->middleware('can:docks.view')->controller(DockController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/bookings', 'book')->middleware('can:docks.create')->name('book');
    Route::post('/bookings/{booking}/arrive', 'arrive')->whereNumber('booking')->middleware('can:docks.edit')->name('arrive');
    Route::post('/bookings/{booking}/depart', 'depart')->whereNumber('booking')->middleware('can:docks.edit')->name('depart');
    Route::delete('/bookings/{booking}', 'cancel')->whereNumber('booking')->middleware('can:docks.create')->name('cancel');
    Route::post('/', 'store')->middleware('can:docks.edit')->name('store');
    Route::post('/{dock}/toggle', 'toggle')->whereNumber('dock')->middleware('can:docks.edit')->name('toggle');
});

// Supplies: stationery and consumables people ask stores for.
Route::prefix('supplies')->name('supplies.')->middleware('can:supplies.view')->controller(SupplyRequestController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->middleware('can:supplies.create')->name('store');
    Route::post('/{supplyRequest}/handle', 'handle')->whereNumber('supplyRequest')->middleware('can:supplies.edit')->name('handle');
    Route::post('/{supplyRequest}/cancel', 'cancel')->whereNumber('supplyRequest')->name('cancel');
});

// Shipments: deliveries coming in and consignments going out.
Route::prefix('shipments')->name('shipments.')->middleware('can:shipments.view')->controller(ShipmentController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/create', 'create')->middleware('can:shipments.create')->name('create');
    Route::post('/', 'store')->middleware('can:shipments.create')->name('store');
    Route::prefix('{shipment}')->whereNumber('shipment')->group(function () {
        Route::get('/edit', 'edit')->middleware('can:shipments.edit')->name('edit');
        Route::put('/', 'update')->middleware('can:shipments.edit')->name('update');
        Route::patch('/status', 'updateStatus')->middleware('can:shipments.edit')->name('status');
        Route::delete('/', 'destroy')->middleware('can:shipments.delete')->name('destroy');
    });
});

// Invoices: matched to purchase orders, approved by someone other than whoever logged them, then paid.
Route::prefix('invoices')->name('invoices.')->middleware('can:invoices.view')->controller(InvoiceController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/export', 'export')->name('export');
    Route::get('/create', 'create')->middleware('can:invoices.create')->name('create');
    Route::post('/', 'store')->middleware('can:invoices.create')->name('store');
    Route::prefix('{invoice}')->whereNumber('invoice')->group(function () {
        Route::get('/', 'show')->name('show');
        Route::get('/edit', 'edit')->middleware('can:invoices.edit')->name('edit');
        Route::put('/', 'update')->middleware('can:invoices.edit')->name('update');
        Route::delete('/', 'destroy')->middleware('can:invoices.delete')->name('destroy');
        Route::post('/move/{move}', 'move')->whereIn('move', array_keys(Invoice::MOVES))->name('move');
    });
});

// Stock: items, how many are in each warehouse, and every movement.
Route::prefix('stock')->name('stock.')->middleware('can:stock.view')->group(function () {
    Route::prefix('warehouses')->name('warehouses.')->controller(WarehouseController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('can:stock.edit')->name('store');
        Route::put('/{warehouse}', 'update')->whereNumber('warehouse')->middleware('can:stock.edit')->name('update');
        Route::delete('/{warehouse}', 'destroy')->whereNumber('warehouse')->middleware('can:stock.delete')->name('destroy');
    });
    Route::prefix('stocktakes')->name('stocktakes.')->controller(StocktakeController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('can:stock.adjust')->name('store');
        Route::get('/{stocktake}', 'show')->whereNumber('stocktake')->name('show');
        Route::put('/{stocktake}', 'update')->whereNumber('stocktake')->middleware('can:stock.adjust')->name('update');
        Route::post('/{stocktake}/apply', 'apply')->whereNumber('stocktake')->middleware('can:stock.adjust')->name('apply');
        Route::post('/{stocktake}/cancel', 'cancel')->whereNumber('stocktake')->middleware('can:stock.adjust')->name('cancel');
    });
    Route::prefix('batches')->name('batches.')->controller(StockBatchController::class)->group(function () {
        Route::get('/expiring', 'expiring')->name('expiring');
        Route::post('/items/{item}', 'store')->whereNumber('item')->middleware('can:stock.adjust')->name('store');
        Route::post('/{batch}/dispose', 'dispose')->whereNumber('batch')->middleware('can:stock.adjust')->name('dispose');
    });
    Route::prefix('reorder')->name('reorder.')->controller(ReorderController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('can:purchase_orders.create')->name('store');
    });
    Route::controller(StockController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/export', 'export')->name('export');
        Route::get('/labels', 'labels')->name('labels');
        Route::get('/create', 'create')->middleware('can:stock.create')->name('create');
        Route::post('/', 'store')->middleware('can:stock.create')->name('store');
        Route::prefix('{item}')->whereNumber('item')->group(function () {
            Route::get('/', 'show')->name('show');
            Route::get('/edit', 'edit')->middleware('can:stock.edit')->name('edit');
            Route::put('/', 'update')->middleware('can:stock.edit')->name('update');
            Route::delete('/', 'destroy')->middleware('can:stock.delete')->name('destroy');
            Route::post('/movements', 'move')->middleware('can:stock.adjust')->name('move');
        });
    });
});

// Contracts: agreements with suppliers, their notice dates and renewals.
Route::prefix('contracts')->name('contracts.')->middleware('can:contracts.view')->controller(ContractController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/create', 'create')->middleware('can:contracts.create')->name('create');
    Route::post('/', 'store')->middleware('can:contracts.create')->name('store');
    Route::prefix('{contract}')->whereNumber('contract')->group(function () {
        Route::get('/', 'show')->name('show');
        Route::get('/edit', 'edit')->middleware('can:contracts.edit')->name('edit');
        Route::put('/', 'update')->middleware('can:contracts.edit')->name('update');
        Route::delete('/', 'destroy')->middleware('can:contracts.delete')->name('destroy');
    });
});

// Budgets: each department's yearly budget against its approved purchase orders.
Route::prefix('budgets')->name('budgets.')->middleware('can:budgets.view')->controller(BudgetController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::put('/', 'update')->middleware('can:budgets.edit')->name('update');
});

// Purchase orders: priced lines, approved by someone other than the requester, then received.
Route::prefix('purchase-orders')->name('purchase-orders.')->middleware('can:purchase_orders.view')->controller(PurchaseOrderController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/export', 'export')->name('export');
    Route::get('/create', 'create')->middleware('can:purchase_orders.create')->name('create');
    Route::post('/', 'store')->middleware('can:purchase_orders.create')->name('store');
    Route::prefix('{order}')->whereNumber('order')->group(function () {
        Route::get('/', 'show')->name('show');
        Route::get('/edit', 'edit')->name('edit');
        Route::put('/', 'update')->name('update');
        Route::delete('/', 'destroy')->middleware('can:purchase_orders.delete')->name('destroy');
        Route::post('/move/{move}', 'move')->whereIn('move', array_keys(PurchaseOrder::MOVES))->name('move');
        Route::post('/notes', 'storeNote')->name('notes.store');
        Route::post('/receive', 'receive')->name('receive');
    });
});
