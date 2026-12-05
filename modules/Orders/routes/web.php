<?php

use Illuminate\Support\Facades\Route;
use Modules\Orders\Http\Controllers\OrderController;
use Modules\Orders\Http\Controllers\OrderSyncController;
use Modules\Orders\Http\Controllers\PosController;

Route::middleware('auth')->group(function () {
    Route::middleware('permission:pos.sell')->group(function () {
        Route::get('pos', [PosController::class, 'index'])->name('pos.index');
        Route::get('pos/registers/{posConfig}', [PosController::class, 'screen'])->whereNumber('posConfig')->name('pos.screen');
        Route::get('pos/catalog', [PosController::class, 'catalog'])->name('pos.catalog');
        Route::post('pos/orders/sync', [OrderSyncController::class, 'sync'])->name('pos.orders.sync');
        Route::get('pos/orders/search', [OrderSyncController::class, 'search'])->name('pos.orders.search');
        Route::get('pos/orders/{order}', [OrderSyncController::class, 'show'])->name('pos.orders.show');
    });

    Route::middleware('permission:orders.view')->prefix('admin')->name('admin.')->group(function () {
        Route::get('orders', [OrderController::class, 'index'])->name('orders.index');
        Route::get('orders/{order}', [OrderController::class, 'show'])->name('orders.show');
    });
});
