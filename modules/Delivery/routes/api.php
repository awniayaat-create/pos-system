<?php

use App\Http\Middleware\EnsureUserIsActive;
use Illuminate\Support\Facades\Route;
use Modules\Delivery\Http\Controllers\DriverAppController;

Route::middleware(['auth:sanctum', EnsureUserIsActive::class])->group(function () {
    require __DIR__.'/shared.php';

    Route::middleware('permission:delivery.drive')->prefix('driver')->name('driver.')->group(function () {
        Route::get('home', [DriverAppController::class, 'home'])->name('home');
        Route::post('online', [DriverAppController::class, 'online'])->name('online');
        Route::post('location', [DriverAppController::class, 'location'])->middleware('throttle:60,1,driver-location')->name('location');
        Route::post('pool/{uuid}/take', [DriverAppController::class, 'take'])->name('take');
        Route::get('runs', [DriverAppController::class, 'runs'])->name('runs');
        Route::post('runs/{uuid}/delivered', [DriverAppController::class, 'delivered'])->name('delivered');
    });
});
