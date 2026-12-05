<?php

use Illuminate\Support\Facades\Route;
use Modules\Inventory\Http\Controllers\StockController;

Route::middleware('auth')->prefix('admin')->name('admin.')->group(function () {
    Route::middleware('permission:stock.view')->group(function () {
        Route::get('stock', [StockController::class, 'index'])->name('stock.index');
        Route::get('stock/moves', [StockController::class, 'moves'])->name('stock.moves');
    });
    Route::middleware('permission:stock.adjust')->group(function () {
        Route::post('stock/{product}/adjust', [StockController::class, 'adjust'])->name('stock.adjust');
        Route::post('stock/{product}/receive', [StockController::class, 'receive'])->name('stock.receive');
    });
});
