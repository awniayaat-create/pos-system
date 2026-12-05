<?php

use App\Http\Middleware\EnsureUserIsActive;
use Illuminate\Support\Facades\Route;
use Modules\Customers\Http\Controllers\PosCustomerController;

Route::middleware(['auth:sanctum', EnsureUserIsActive::class, 'permission:pos.sell'])->prefix('pos')->name('pos.')->group(function () {
    Route::get('customers', [PosCustomerController::class, 'index'])->middleware('permission:customers.view')->name('customers.index');
    Route::get('customers/{customer}', [PosCustomerController::class, 'show'])->middleware('permission:customers.view')->name('customers.show');
    Route::post('customers', [PosCustomerController::class, 'store'])->middleware('permission:customers.edit')->name('customers.store');
    Route::post('customers/{customer}/payments', [PosCustomerController::class, 'payment'])->middleware('permission:customers.collect')->name('customers.payments');
});
