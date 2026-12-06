<?php

use App\Http\Middleware\EnsureUserIsActive;
use Illuminate\Support\Facades\Route;
use Modules\Restaurant\Http\Controllers\KitchenController;
use Modules\Restaurant\Http\Controllers\WaiterController;

Route::middleware(['auth:sanctum', EnsureUserIsActive::class])->group(function () {
    $api = true;
    require __DIR__.'/tickets.php';
    Route::get('pos/restaurant/waiter', [WaiterController::class, 'api'])->middleware('permission:restaurant.serve')->name('pos.restaurant.waiter');

    Route::prefix('kitchen')->name('kitchen.')->middleware('permission:kitchen.view')->group(function () {
        Route::get('tickets', [KitchenController::class, 'tickets'])->name('tickets');
        Route::post('tickets/{kitchenTicket}/state', [KitchenController::class, 'state'])->name('state');
    });
});
