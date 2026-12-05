<?php

use Illuminate\Support\Facades\Route;
use Modules\Delivery\Http\Controllers\CallCenterController;
use Modules\Delivery\Http\Controllers\DispatchController;
use Modules\Delivery\Http\Controllers\DriverAppController;
use Modules\Delivery\Http\Controllers\DriverController;

Route::middleware('auth')->group(function () {
    require __DIR__.'/shared.php';

    Route::middleware('permission:delivery.call_center')->prefix('call-center')->name('delivery.call-center')->group(function () {
        Route::get('/', [CallCenterController::class, 'index']);
        Route::get('lookup', [CallCenterController::class, 'lookup'])->name('.lookup');
        Route::get('today', [CallCenterController::class, 'todayJson'])->name('.today');
        Route::post('orders', [CallCenterController::class, 'store'])->name('.store');
    });

    Route::middleware('permission:delivery.dispatch')->group(function () {
        Route::get('dispatch', [DispatchController::class, 'index'])->name('delivery.dispatch');
        Route::get('dispatch/state', [DispatchController::class, 'poll'])->name('delivery.dispatch.state');
    });

    Route::middleware('permission:delivery.drivers')->prefix('admin/drivers')->name('admin.drivers.')->group(function () {
        Route::get('/', [DriverController::class, 'index'])->name('index');
        Route::post('/', [DriverController::class, 'store'])->name('store');
        Route::put('{driver}', [DriverController::class, 'update'])->name('update');
    });

    Route::middleware('permission:delivery.drive')->prefix('driver')->name('driver.')->group(function () {
        Route::get('/', [DriverAppController::class, 'index'])->name('index');
        Route::get('runs', [DriverAppController::class, 'runs'])->name('runs');
        Route::post('runs/{uuid}/delivered', [DriverAppController::class, 'delivered'])->name('delivered');
    });
});
