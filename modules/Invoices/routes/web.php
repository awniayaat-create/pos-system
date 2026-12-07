<?php

use Illuminate\Support\Facades\Route;
use Modules\Invoices\Http\Controllers\DocumentController;

Route::middleware(['auth', 'permission:invoices.view'])->prefix('admin/invoices')->name('admin.invoices.')->group(function () {
    Route::get('/', [DocumentController::class, 'index'])->name('index');
    Route::get('{doc}', [DocumentController::class, 'show'])->whereNumber('doc')->name('show');
    Route::get('{doc}/print', [DocumentController::class, 'print'])->whereNumber('doc')->name('print');

    Route::middleware('permission:invoices.manage')->group(function () {
        Route::get('create', [DocumentController::class, 'create'])->name('create');
        Route::get('customers', [DocumentController::class, 'customers'])->name('customers');
        Route::post('/', [DocumentController::class, 'store'])->name('store');
        Route::get('{doc}/edit', [DocumentController::class, 'edit'])->whereNumber('doc')->name('edit');
        Route::put('{doc}', [DocumentController::class, 'update'])->whereNumber('doc')->name('update');
        Route::delete('{doc}', [DocumentController::class, 'destroy'])->whereNumber('doc')->name('destroy');
        Route::post('{doc}/status', [DocumentController::class, 'status'])->whereNumber('doc')->name('status');
        Route::post('{doc}/convert', [DocumentController::class, 'convert'])->whereNumber('doc')->name('convert');
        Route::post('{doc}/post', [DocumentController::class, 'post'])->whereNumber('doc')->name('post');
        Route::post('{doc}/payments', [DocumentController::class, 'pay'])->whereNumber('doc')->name('pay');
    });
});
