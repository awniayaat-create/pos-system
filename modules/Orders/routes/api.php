<?php

use App\Http\Middleware\EnsureUserIsActive;
use Illuminate\Support\Facades\Route;
use Modules\Orders\Http\Controllers\OrderSyncController;
use Modules\Orders\Http\Controllers\PosController;

// Apps (Flutter, Windows) — same work as the web cashier screen, with a Sanctum token.
Route::middleware(['auth:sanctum', EnsureUserIsActive::class, 'permission:pos.sell'])->prefix('pos')->name('pos.')->group(function () {
    Route::get('registers', [PosController::class, 'index'])->name('registers');
    Route::get('registers/{posConfig}/bootstrap', [PosController::class, 'bootstrap'])->whereNumber('posConfig')->name('bootstrap');
    Route::get('catalog', [PosController::class, 'catalog'])->name('catalog');
    Route::post('orders/sync', [OrderSyncController::class, 'sync'])->middleware('throttle:120,1')->name('orders.sync');
    Route::get('orders/search', [OrderSyncController::class, 'search'])->name('orders.search');
    Route::get('orders/{order}', [OrderSyncController::class, 'show'])->name('orders.show');
});
