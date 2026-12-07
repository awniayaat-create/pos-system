<?php

use Illuminate\Support\Facades\Route;
use Modules\Inventory\Http\Controllers\CountController;
use Modules\Inventory\Http\Controllers\ExpiryController;
use Modules\Inventory\Http\Controllers\PickingController;
use Modules\Inventory\Http\Controllers\SetupController;
use Modules\Inventory\Http\Controllers\StockAppController;
use Modules\Inventory\Http\Controllers\StockController;

Route::middleware('auth')->prefix('admin')->name('admin.')->group(function () {
    Route::middleware('permission:stock.view')->group(function () {
        Route::get('stock', [StockController::class, 'index'])->name('stock.index');
        Route::get('stock/moves', [StockController::class, 'moves'])->name('stock.moves');
        Route::get('stock/products', [StockController::class, 'products'])->name('stock.products');
        Route::get('stock/expiry', [ExpiryController::class, 'index'])->name('stock.expiry');
        Route::get('pickings', [PickingController::class, 'index'])->name('pickings.index');
        Route::get('pickings/{picking}', [PickingController::class, 'edit'])->whereNumber('picking')->name('pickings.edit');
        Route::get('counts', [CountController::class, 'index'])->name('counts.index');
        Route::get('counts/{count}', [CountController::class, 'show'])->name('counts.show');
    });
    Route::middleware('permission:stock.adjust')->group(function () {
        Route::post('stock/lots/{lot}/scrap', [ExpiryController::class, 'scrap'])->name('stock.lots.scrap');
        Route::post('stock/{product}/adjust', [StockController::class, 'adjust'])->name('stock.adjust');
        Route::post('stock/{product}/receive', [StockController::class, 'receive'])->name('stock.receive');
        Route::post('stock/{product}/reorder', [StockController::class, 'reorder'])->name('stock.reorder');

        Route::get('pickings/new', [PickingController::class, 'create'])->name('pickings.create');
        Route::post('pickings', [PickingController::class, 'store'])->name('pickings.store');
        Route::put('pickings/{picking}', [PickingController::class, 'update'])->name('pickings.update');
        Route::post('pickings/{picking}/validate', [PickingController::class, 'validatePicking'])->name('pickings.validate');
        Route::post('pickings/{picking}/cancel', [PickingController::class, 'cancel'])->name('pickings.cancel');

        Route::post('counts', [CountController::class, 'store'])->name('counts.store');
        Route::put('counts/{count}', [CountController::class, 'update'])->name('counts.update');
        Route::post('counts/{count}/cancel', [CountController::class, 'cancel'])->name('counts.cancel');
    });
    Route::middleware('permission:stock.configure')->prefix('inventory')->name('inventory.')->group(function () {
        Route::get('setup', [SetupController::class, 'index'])->name('setup');
        Route::post('locations', [SetupController::class, 'storeLocation'])->name('locations.store');
        Route::put('locations/{location}', [SetupController::class, 'updateLocation'])->name('locations.update');
        Route::post('suppliers', [SetupController::class, 'saveSupplier'])->name('suppliers.store');
        Route::put('suppliers/{supplier}', [SetupController::class, 'saveSupplier'])->name('suppliers.update');
        Route::put('registers', [SetupController::class, 'registers'])->name('registers');
    });
});

// The warehouse app on a phone: scan to look up, count and receive.
Route::middleware(['auth', 'permission:stock.view'])->prefix('stock-app')->name('stock-app.')->group(function () {
    Route::get('/', [StockAppController::class, 'show'])->name('show');
    Route::get('lookup', [StockAppController::class, 'lookup'])->name('lookup');
    Route::get('counts/{count}', [StockAppController::class, 'count'])->name('counts.show');
    Route::middleware('permission:stock.adjust')->group(function () {
        Route::post('counts', [StockAppController::class, 'startCount'])->name('counts.store');
        Route::post('counts/{count}/scan', [StockAppController::class, 'scan'])->name('counts.scan');
        Route::post('counts/{count}/validate', [StockAppController::class, 'validateCount'])->name('counts.validate');
        Route::post('receive', [StockAppController::class, 'receive'])->name('receive');
    });
});
