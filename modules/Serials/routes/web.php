<?php

use Illuminate\Support\Facades\Route;
use Modules\Serials\Http\Controllers\SerialController;

Route::middleware(['auth', 'permission:pos.sell'])->group(function () {
    Route::get('pos/serials/lookup', [SerialController::class, 'lookup'])->name('pos.serials.lookup');
});

Route::middleware(['auth', 'permission:serials.manage'])->prefix('admin/serials')->name('admin.serials.')->group(function () {
    Route::get('/', [SerialController::class, 'index'])->name('index');
    Route::post('/', [SerialController::class, 'store'])->name('store');
    Route::put('{unit}', [SerialController::class, 'update'])->whereNumber('unit')->name('update');
    Route::post('products', [SerialController::class, 'track'])->name('products.store');
    Route::delete('products/{product}', [SerialController::class, 'untrack'])->whereNumber('product')->name('products.destroy');
});
