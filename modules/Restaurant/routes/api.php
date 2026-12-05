<?php

use App\Http\Middleware\EnsureUserIsActive;
use Illuminate\Support\Facades\Route;
use Modules\Restaurant\Http\Controllers\KitchenController;

Route::middleware(['auth:sanctum', EnsureUserIsActive::class])->group(function () {
    $api = true;
    require __DIR__.'/tickets.php';

    Route::prefix('kitchen')->name('kitchen.')->middleware('permission:kitchen.view')->group(function () {
        Route::get('tickets', [KitchenController::class, 'tickets'])->name('tickets');
        Route::post('tickets/{kitchenTicket}/state', [KitchenController::class, 'state'])->name('state');
    });
});
