<?php

use Illuminate\Support\Facades\Route;
use Modules\Payments\Http\Controllers\PaymentMethodController;

Route::middleware(['auth', 'permission:payments.configure'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('payment-methods', [PaymentMethodController::class, 'index'])->name('payment-methods.index');
    Route::post('payment-methods', [PaymentMethodController::class, 'store'])->name('payment-methods.store');
    Route::put('payment-methods/{paymentMethod}', [PaymentMethodController::class, 'update'])->name('payment-methods.update');
});
