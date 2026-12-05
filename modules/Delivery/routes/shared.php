<?php

use Illuminate\Support\Facades\Route;
use Modules\Delivery\Http\Controllers\DispatchController;

// Shared by the web screens (session) and apps (routes/api.php, Sanctum): hand an order to a driver.
Route::middleware('permission:delivery.dispatch')->prefix('pos/delivery')->name('pos.delivery.')->group(function () {
    Route::post('orders/{uuid}/driver', [DispatchController::class, 'assign'])->name('assign');
    Route::post('orders/{uuid}/delivered', [DispatchController::class, 'delivered'])->name('delivered');
});
