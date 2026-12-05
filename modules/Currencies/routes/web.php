<?php

use Illuminate\Support\Facades\Route;
use Modules\Currencies\Http\Controllers\ExchangeRateController;

Route::middleware('auth')->prefix('admin/currencies')->name('admin.currencies.')->group(function () {
    Route::get('/', [ExchangeRateController::class, 'index'])->middleware('permission:currencies.view')->name('index');
    Route::middleware('permission:currencies.manage')->group(function () {
        Route::post('rates', [ExchangeRateController::class, 'store'])->name('rates.store');
        Route::get('products', [ExchangeRateController::class, 'products'])->name('products');
        Route::post('prices', [ExchangeRateController::class, 'price'])->name('prices.store');
    });
});
