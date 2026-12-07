<?php

use Illuminate\Support\Facades\Route;
use Modules\CustomerDisplay\Http\Controllers\DisplayController;

Route::middleware(['auth', 'permission:pos.sell'])->group(function () {
    Route::get('pos/registers/{posConfig}/display', [DisplayController::class, 'show'])->whereNumber('posConfig')->name('pos.display.show');
    Route::post('pos/registers/{posConfig}/display', [DisplayController::class, 'push'])->whereNumber('posConfig')->middleware('throttle:240,1')->name('pos.display.push');
});

// A tablet facing the customer opens the signed link once; no login on that device.
Route::middleware('signed')->group(function () {
    Route::get('display/{posConfig}', [DisplayController::class, 'public'])->whereNumber('posConfig')->name('display.public');
    Route::get('display/{posConfig}/state', [DisplayController::class, 'state'])->whereNumber('posConfig')->middleware('throttle:120,1')->name('display.state');
});
