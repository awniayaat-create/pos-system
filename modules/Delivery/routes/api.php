<?php

use App\Http\Middleware\EnsureUserIsActive;
use Illuminate\Support\Facades\Route;
use Modules\Delivery\Http\Controllers\DriverAppController;

Route::middleware(['auth:sanctum', EnsureUserIsActive::class])->group(function () {
    require __DIR__.'/shared.php';

    Route::middleware('permission:delivery.drive')->prefix('driver')->name('driver.')->group(function () {
        Route::get('runs', [DriverAppController::class, 'runs'])->name('runs');
        Route::post('runs/{uuid}/delivered', [DriverAppController::class, 'delivered'])->name('delivered');
    });
});
