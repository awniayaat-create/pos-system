<?php

use Illuminate\Support\Facades\Route;
use Modules\Installments\Http\Controllers\InstallmentController;

Route::middleware('auth')->prefix('admin/installments')->name('admin.installments.')->group(function () {
    Route::middleware('permission:installments.view')->group(function () {
        Route::get('/', [InstallmentController::class, 'index'])->name('index');
        Route::get('{plan}', [InstallmentController::class, 'show'])->whereNumber('plan')->name('show');
        Route::post('{plan}/remind', [InstallmentController::class, 'remind'])->whereNumber('plan')->name('remind');
    });
    Route::middleware('permission:installments.manage')->group(function () {
        Route::get('customers', [InstallmentController::class, 'customers'])->name('customers');
        Route::post('/', [InstallmentController::class, 'store'])->name('store');
        Route::post('{plan}/cancel', [InstallmentController::class, 'cancel'])->whereNumber('plan')->name('cancel');
    });
});
