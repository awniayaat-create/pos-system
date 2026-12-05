<?php

use Illuminate\Support\Facades\Route;
use Modules\Wallets\Http\Controllers\WalletController;

// Shared by web (session) and /api/v1 (Sanctum).
Route::middleware(['permission:pos.sell', 'throttle:60,1'])->prefix('pos/wallets')->name('pos.wallets.')->group(function () {
    Route::post('zaincash', [WalletController::class, 'start'])->name('zaincash.start');
    Route::get('{payment}', [WalletController::class, 'status'])->whereNumber('payment')->name('status');
});
