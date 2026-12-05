<?php

use Illuminate\Support\Facades\Route;
use Modules\BranchSync\Http\Controllers\HeadOfficeApiController;
use Modules\BranchSync\Http\Middleware\AuthenticateBranch;

// Branch servers talk to head office here with their branch token (not a user's token).
Route::prefix('hq')->name('hq.')->middleware([AuthenticateBranch::class, 'throttle:120,1'])->group(function () {
    Route::post('hello', [HeadOfficeApiController::class, 'hello'])->name('hello');
    Route::post('orders', [HeadOfficeApiController::class, 'orders'])->name('orders');
    Route::post('stock', [HeadOfficeApiController::class, 'stock'])->name('stock');
    Route::get('catalog', [HeadOfficeApiController::class, 'catalog'])->name('catalog');
});
