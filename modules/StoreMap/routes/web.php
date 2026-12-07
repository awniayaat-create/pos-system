<?php

use Illuminate\Support\Facades\Route;
use Modules\StoreMap\Http\Controllers\StoreMapController;

Route::middleware(['auth', 'permission:storemap.view'])->group(function () {
    Route::get('store-map', [StoreMapController::class, 'show'])->name('storemap.show');
    Route::get('store-map/data', [StoreMapController::class, 'data'])->name('storemap.data');
    Route::get('store-map/find', [StoreMapController::class, 'find'])->name('storemap.find');
});

Route::middleware(['auth', 'permission:storemap.manage'])->prefix('admin/store-map')->name('admin.storemap.')->group(function () {
    Route::get('/', [StoreMapController::class, 'editor'])->name('editor');
    Route::post('areas', [StoreMapController::class, 'saveArea'])->name('areas.store');
    Route::put('areas/{area}', [StoreMapController::class, 'saveArea'])->name('areas.update');
    Route::delete('areas/{area}', [StoreMapController::class, 'deleteArea'])->name('areas.destroy');
    Route::put('areas/{area}/layout', [StoreMapController::class, 'saveLayout'])->name('areas.layout');
});
