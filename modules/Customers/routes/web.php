<?php

use Illuminate\Support\Facades\Route;
use Modules\Customers\Http\Controllers\CustomerController;
use Modules\Customers\Http\Controllers\PosCustomerController;

Route::middleware('auth')->group(function () {
    Route::prefix('admin')->name('admin.')->group(function () {
        Route::middleware('permission:customers.view')->group(function () {
            Route::get('customers', [CustomerController::class, 'index'])->name('customers.index');
            Route::get('customers/{customer}', [CustomerController::class, 'show'])->name('customers.show');
            Route::get('customers/{customer}/statement.csv', [CustomerController::class, 'export'])->name('customers.export');
        });
        Route::middleware('permission:customers.edit')->group(function () {
            Route::post('customers', [CustomerController::class, 'store'])->name('customers.store');
            Route::put('customers/{customer}', [CustomerController::class, 'update'])->name('customers.update');
            Route::delete('customers/{customer}', [CustomerController::class, 'destroy'])->name('customers.destroy');
        });
        Route::post('customers/{customer}/payments', [CustomerController::class, 'payment'])->middleware('permission:customers.collect')->name('customers.payments');
        Route::post('customers/{customer}/adjustments', [CustomerController::class, 'adjust'])->middleware('permission:customers.adjust')->name('customers.adjust');
    });

    Route::prefix('pos')->name('pos.')->middleware('permission:pos.sell')->group(function () {
        Route::get('customers', [PosCustomerController::class, 'index'])->middleware('permission:customers.view')->name('customers.index');
        Route::get('customers/{customer}', [PosCustomerController::class, 'show'])->middleware('permission:customers.view')->name('customers.show');
        Route::post('customers', [PosCustomerController::class, 'store'])->middleware('permission:customers.edit')->name('customers.store');
        Route::post('customers/{customer}/payments', [PosCustomerController::class, 'payment'])->middleware('permission:customers.collect')->name('customers.payments');
    });
});
