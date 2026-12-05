<?php

use App\Http\Middleware\EnsureUserIsActive;
use Illuminate\Support\Facades\Route;
use Modules\Channels\Http\Controllers\ChannelApiController;

Route::middleware(['auth:sanctum', EnsureUserIsActive::class])->group(function () {
    require __DIR__.'/pos.php';
});

// Delivery apps: the channel's key as a bearer token, no user.
Route::middleware('throttle:120,1')->prefix('channels/{code}')->name('channels.')->group(function () {
    Route::get('menu', [ChannelApiController::class, 'menu'])->name('menu');
    Route::post('orders', [ChannelApiController::class, 'store'])->name('orders.store');
    Route::get('orders/{externalId}', [ChannelApiController::class, 'show'])->name('orders.show');
    Route::post('orders/{externalId}/cancel', [ChannelApiController::class, 'cancel'])->name('orders.cancel');
});
