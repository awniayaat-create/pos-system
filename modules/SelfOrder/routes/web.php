<?php

use Illuminate\Support\Facades\Route;
use Modules\SelfOrder\Http\Controllers\MenuController;
use Modules\SelfOrder\Http\Controllers\PointController;

// Public: what a customer's phone or the kiosk opens. The token in the link is the only key.
Route::prefix('s/{token}')->where(['token' => '[a-z0-9]{16,40}'])->name('self-order.')->group(function () {
    Route::get('/', [MenuController::class, 'show'])->name('menu');
    Route::post('orders', [MenuController::class, 'store'])->middleware('throttle:12,1')->name('orders.store');
    Route::get('orders/{uuid}', [MenuController::class, 'status'])->whereUuid('uuid')->middleware('throttle:60,1')->name('orders.status');
});

Route::middleware(['auth', 'permission:self_order.manage'])->prefix('admin/self-order')->name('admin.self-order.')->group(function () {
    Route::get('/', [PointController::class, 'index'])->name('index');
    Route::get('print', [PointController::class, 'print'])->name('print');
    Route::post('points', [PointController::class, 'store'])->name('store');
    Route::put('points/{point}', [PointController::class, 'update'])->name('update');
    Route::post('points/{point}/token', [PointController::class, 'token'])->name('token');
    Route::delete('points/{point}', [PointController::class, 'destroy'])->name('destroy');
});
