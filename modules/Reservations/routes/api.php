<?php

use App\Http\Middleware\EnsureUserIsActive;
use Illuminate\Support\Facades\Route;
use Modules\Reservations\Http\Controllers\ReservationController;

Route::middleware(['auth:sanctum', EnsureUserIsActive::class, 'permission:reservations.manage'])->group(function () {
    Route::post('reservations', [ReservationController::class, 'store'])->name('reservations.store');
    Route::post('reservations/{reservation}/status', [ReservationController::class, 'status'])->name('reservations.status');
});
