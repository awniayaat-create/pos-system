<?php

use Illuminate\Support\Facades\Route;
use Modules\Combos\Http\Controllers\ComboController;

Route::middleware(['auth', 'permission:combos.manage'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('combos', [ComboController::class, 'index'])->name('combos.index');
    Route::put('combos/{product}', [ComboController::class, 'update'])->whereNumber('product')->name('combos.update');
    Route::delete('combos/{product}', [ComboController::class, 'destroy'])->whereNumber('product')->name('combos.destroy');
});
