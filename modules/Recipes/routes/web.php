<?php

use Illuminate\Support\Facades\Route;
use Modules\Recipes\Http\Controllers\ProductionController;
use Modules\Recipes\Http\Controllers\RecipeController;

Route::middleware('auth')->prefix('admin')->name('admin.')->group(function () {
    Route::middleware('permission:recipes.view')->group(function () {
        Route::get('recipes', [RecipeController::class, 'index'])->name('recipes.index');
        Route::get('recipes/products', [RecipeController::class, 'products'])->name('recipes.products');
        Route::get('recipes/{product}', [RecipeController::class, 'show'])->whereNumber('product')->name('recipes.show');
    });
    Route::middleware('permission:recipes.manage')->group(function () {
        Route::put('recipes/{product}', [RecipeController::class, 'store'])->whereNumber('product')->name('recipes.store');
        Route::delete('recipes/{product}', [RecipeController::class, 'destroy'])->whereNumber('product')->name('recipes.destroy');
    });
    Route::middleware('permission:kitchen.produce')->group(function () {
        Route::get('production', [ProductionController::class, 'index'])->name('production.index');
        Route::post('production', [ProductionController::class, 'produce'])->name('production.store');
        Route::post('production/waste', [ProductionController::class, 'waste'])->name('production.waste');
    });
});
