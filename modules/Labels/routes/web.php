<?php

use Illuminate\Support\Facades\Route;
use Modules\Labels\Http\Controllers\LabelController;
use Modules\Labels\Http\Controllers\TemplateController;

Route::middleware(['auth', 'permission:labels.print'])->prefix('admin/labels')->name('admin.labels.')->group(function () {
    Route::get('/', [LabelController::class, 'index'])->name('index');
    Route::get('products', [LabelController::class, 'products'])->name('products');
    Route::post('printed', [LabelController::class, 'printed'])->name('printed');
    Route::post('barcodes', [LabelController::class, 'assignBarcodes'])->middleware('permission:products.edit')->name('barcodes');

    Route::middleware('permission:labels.design')->group(function () {
        Route::post('templates', [TemplateController::class, 'store'])->name('templates.store');
        Route::put('templates/{template}', [TemplateController::class, 'update'])->name('templates.update');
        Route::delete('templates/{template}', [TemplateController::class, 'destroy'])->name('templates.destroy');
    });
});
