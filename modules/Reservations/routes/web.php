<?php

use Illuminate\Support\Facades\Route;
use Modules\Reservations\Http\Controllers\BookingController;
use Modules\Reservations\Http\Controllers\ReservationController;

Route::middleware(['auth', 'permission:reservations.manage'])->group(function () {
    Route::get('admin/reservations', [ReservationController::class, 'index'])->name('admin.reservations.index');
    Route::post('admin/reservations', [ReservationController::class, 'store'])->name('admin.reservations.store');
    Route::put('admin/reservations/{reservation}', [ReservationController::class, 'update'])->name('admin.reservations.update');
    Route::post('admin/reservations/{reservation}/status', [ReservationController::class, 'status'])->name('admin.reservations.status');
});

Route::get('book', [BookingController::class, 'show'])->name('reservations.book');
Route::post('book', [BookingController::class, 'store'])->middleware('throttle:6,1')->name('reservations.book.store');
Route::get('book/{token}', [BookingController::class, 'status'])->where('token', '[A-Za-z0-9]{24}')->name('reservations.status');
Route::post('book/{token}/cancel', [BookingController::class, 'cancel'])->where('token', '[A-Za-z0-9]{24}')->middleware('throttle:6,1')->name('reservations.cancel');
