<?php

use Illuminate\Support\Facades\Route;
use Modules\Pricelists\Http\Controllers\OrderTypeController;
use Modules\Pricelists\Http\Controllers\PricelistController;

Route::middleware(['auth', 'permission:pricelists.manage'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('pricelists', [PricelistController::class, 'index'])->name('pricelists.index');
    Route::post('pricelists', [PricelistController::class, 'store'])->name('pricelists.store');
    Route::put('pricelists/{pricelist}', [PricelistController::class, 'update'])->name('pricelists.update');
    Route::delete('pricelists/{pricelist}', [PricelistController::class, 'destroy'])->name('pricelists.destroy');
    Route::get('pricelists-customers', [PricelistController::class, 'customers'])->name('pricelists.customers');
    Route::post('order-types', [OrderTypeController::class, 'store'])->name('order-types.store');
    Route::put('order-types/{orderType}', [OrderTypeController::class, 'update'])->name('order-types.update');
    Route::delete('order-types/{orderType}', [OrderTypeController::class, 'destroy'])->name('order-types.destroy');
});
