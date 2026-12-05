<?php

use Illuminate\Support\Facades\Route;
use Modules\Catalog\Http\Controllers\AvailabilityController;
use Modules\Catalog\Http\Controllers\CategoryController;
use Modules\Catalog\Http\Controllers\ProductController;
use Modules\Catalog\Http\Controllers\TaxController;
use Modules\Catalog\Http\Controllers\VariantController;

Route::middleware(['auth', 'permission:products.availability'])
    ->post('products/{product}/availability', AvailabilityController::class)->name('products.availability');

Route::middleware('auth')->prefix('admin')->name('admin.')->group(function () {
    Route::get('products', [ProductController::class, 'index'])->middleware('permission:products.view')->name('products.index');
    Route::middleware('permission:products.edit')->group(function () {
        Route::get('products/create', [ProductController::class, 'create'])->name('products.create');
        Route::post('products', [ProductController::class, 'store'])->name('products.store');
        Route::get('products/{product}/edit', [ProductController::class, 'edit'])->name('products.edit');
        Route::post('products/{product}', [ProductController::class, 'update'])->name('products.update'); // POST: the form may carry an image
        Route::delete('products/{product}', [ProductController::class, 'destroy'])->name('products.destroy');
        Route::post('products/{product}/variants', [VariantController::class, 'store'])->name('products.variants.store');
    });

    Route::middleware('permission:catalog.configure')->group(function () {
        Route::get('categories', [CategoryController::class, 'index'])->name('categories.index');
        Route::post('categories', [CategoryController::class, 'store'])->name('categories.store');
        Route::put('categories/{category}', [CategoryController::class, 'update'])->name('categories.update');
        Route::delete('categories/{category}', [CategoryController::class, 'destroy'])->name('categories.destroy');
        Route::get('taxes', [TaxController::class, 'index'])->name('taxes.index');
        Route::post('taxes', [TaxController::class, 'store'])->name('taxes.store');
        Route::put('taxes/{tax}', [TaxController::class, 'update'])->name('taxes.update');
    });
});
