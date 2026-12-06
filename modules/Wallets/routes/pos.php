<?php

use Illuminate\Support\Facades\Route;
use Modules\Wallets\Http\Controllers\WalletController;
use Modules\Wallets\Services\Gateways;

// Shared by web (session) and /api/v1 (Sanctum).
Route::middleware(['permission:pos.sell', 'throttle:60,1'])->prefix('pos/wallets')->name('pos.wallets.')->group(function () {
    Route::post('{provider}', [WalletController::class, 'start'])->whereIn('provider', Gateways::PROVIDERS)->name('start');
    Route::get('{payment}', [WalletController::class, 'status'])->whereNumber('payment')->name('status');
});
