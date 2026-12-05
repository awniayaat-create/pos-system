<?php

use Illuminate\Support\Facades\Route;
use Modules\Promotions\Http\Controllers\PromotionController;

Route::middleware(['auth', 'permission:promotions.manage'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('promotions', [PromotionController::class, 'index'])->name('promotions.index');
    Route::post('promotions', [PromotionController::class, 'store'])->name('promotions.store');
    Route::put('promotions/{promotion}', [PromotionController::class, 'update'])->name('promotions.update');
    Route::delete('promotions/{promotion}', [PromotionController::class, 'destroy'])->name('promotions.destroy');
});
