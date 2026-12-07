<?php

use Illuminate\Support\Facades\Route;
use Modules\Purchasing\Http\Controllers\BillController;
use Modules\Purchasing\Http\Controllers\PurchaseOrderController;
use Modules\Purchasing\Http\Controllers\ScanReceiveController;

Route::middleware('auth')->prefix('admin')->name('admin.')->group(function () {
    Route::middleware('permission:purchases.view')->group(function () {
        Route::get('purchases', [PurchaseOrderController::class, 'index'])->name('purchases.index');
        Route::get('purchases/{order}', [PurchaseOrderController::class, 'show'])->whereNumber('order')->name('purchases.show');
        Route::get('bills', [BillController::class, 'index'])->name('bills.index');
    });
    Route::middleware('permission:purchases.manage')->group(function () {
        Route::get('purchases/new', [PurchaseOrderController::class, 'create'])->name('purchases.create');
        Route::get('purchases/products', [PurchaseOrderController::class, 'products'])->name('purchases.products');
        Route::post('purchases', [PurchaseOrderController::class, 'store'])->name('purchases.store');
        Route::put('purchases/{order}', [PurchaseOrderController::class, 'update'])->name('purchases.update');
        Route::post('purchases/{order}/send', [PurchaseOrderController::class, 'send'])->name('purchases.send');
        Route::post('purchases/{order}/receive', [PurchaseOrderController::class, 'receive'])->name('purchases.receive');
        Route::post('purchases/{order}/cancel', [PurchaseOrderController::class, 'cancel'])->name('purchases.cancel');
        Route::post('bills', [BillController::class, 'store'])->name('bills.store');
    });
    Route::post('bills/{bill}/pay', [BillController::class, 'pay'])->middleware('permission:payables.pay')->name('bills.pay');
});

Route::middleware(['auth', 'permission:purchases.manage'])->prefix('stock-app/purchases')->name('stock-app.')->group(function () {
    Route::get('/', [ScanReceiveController::class, 'index'])->name('purchases');
    Route::post('{order}/receive', [ScanReceiveController::class, 'receive'])->whereNumber('order')->name('purchases.receive');
});
