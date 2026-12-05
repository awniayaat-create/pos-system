<?php

use Illuminate\Support\Facades\Route;
use Modules\Sessions\Http\Controllers\DeviceController;
use Modules\Sessions\Http\Controllers\PosConfigController;
use Modules\Sessions\Http\Controllers\PosSessionApiController;
use Modules\Sessions\Http\Controllers\SessionController;

Route::middleware('auth')->group(function () {
    Route::prefix('admin')->name('admin.')->group(function () {
        Route::middleware('permission:pos_configs.manage')->group(function () {
            Route::get('registers', [PosConfigController::class, 'index'])->name('pos-configs.index');
            Route::post('registers', [PosConfigController::class, 'store'])->name('pos-configs.store');
            Route::put('registers/{posConfig}', [PosConfigController::class, 'update'])->name('pos-configs.update');
        });
        Route::middleware('permission:devices.manage')->group(function () {
            Route::get('devices', [DeviceController::class, 'index'])->name('devices.index');
            Route::delete('devices/{device}', [DeviceController::class, 'destroy'])->name('devices.destroy');
            Route::delete('api-tokens/{token}', [DeviceController::class, 'revokeToken'])->name('api-tokens.destroy');
        });
        Route::middleware('permission:sessions.view')->group(function () {
            Route::get('sessions', [SessionController::class, 'index'])->name('sessions.index');
            Route::get('sessions/{session}', [SessionController::class, 'show'])->name('sessions.show');
        });
    });

    // Cashier screen (JSON).
    Route::prefix('pos')->name('pos.')->middleware('permission:pos.sell')->group(function () {
        Route::post('registers/{posConfig}/sessions', [PosSessionApiController::class, 'open'])->name('sessions.open');
        Route::get('sessions/{session}/report', [PosSessionApiController::class, 'report'])->name('sessions.report');
        Route::post('sessions/{session}/cash-moves', [PosSessionApiController::class, 'cashMove'])->name('sessions.cash-moves');
        Route::post('heartbeat', [PosSessionApiController::class, 'heartbeat'])->name('heartbeat');
        Route::post('sessions/{session}/close', [PosSessionApiController::class, 'close'])->middleware('permission:pos.close_session')->name('sessions.close');
    });
});
