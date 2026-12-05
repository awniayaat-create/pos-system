<?php

use App\Http\Middleware\EnsureUserIsActive;
use Illuminate\Support\Facades\Route;
use Modules\Loyalty\Http\Controllers\PosLoyaltyController;

Route::middleware(['auth:sanctum', EnsureUserIsActive::class, 'permission:pos.sell'])->prefix('pos/loyalty')->name('pos.loyalty.')->group(function () {
    Route::get('cards/{code}', [PosLoyaltyController::class, 'card'])->name('card');
    Route::get('customers/{customer}', [PosLoyaltyController::class, 'points'])->whereNumber('customer')->name('points');
});
