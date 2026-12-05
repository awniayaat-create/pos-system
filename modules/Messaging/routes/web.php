<?php

use Illuminate\Support\Facades\Route;
use Modules\Messaging\Http\Controllers\DebtorsController;
use Modules\Messaging\Http\Controllers\PosMessagingController;
use Modules\Messaging\Http\Controllers\PublicController;
use Modules\Messaging\Http\Controllers\SettingsController;

// Opened by customers from WhatsApp.
Route::get('r/{uuid}', [PublicController::class, 'receipt'])->middleware('throttle:60,1')->name('receipt.show');
Route::get('s/{customer}', [PublicController::class, 'statement'])->whereNumber('customer')->middleware(['signed', 'throttle:60,1'])->name('statement.show');

Route::middleware('auth')->group(function () {
    Route::prefix('admin/messaging')->name('admin.messaging.')->group(function () {
        Route::middleware('permission:messaging.send')->group(function () {
            Route::get('debtors', [DebtorsController::class, 'index'])->name('debtors');
            Route::post('debtors/{customer}/remind', [DebtorsController::class, 'remind'])->whereNumber('customer')->name('remind');
            Route::post('debtors/remind-all', [DebtorsController::class, 'remindAll'])->middleware('throttle:3,1')->name('remind-all');
        });
        Route::middleware('permission:messaging.configure')->group(function () {
            Route::get('settings', [SettingsController::class, 'show'])->name('settings');
            Route::put('settings', [SettingsController::class, 'update'])->name('settings.update');
            Route::post('settings/test', [SettingsController::class, 'test'])->middleware('throttle:10,1')->name('settings.test');
        });
    });

    Route::post('pos/messaging/receipt', [PosMessagingController::class, 'receipt'])->middleware(['permission:pos.sell', 'throttle:60,1'])->name('pos.messaging.receipt');
});
