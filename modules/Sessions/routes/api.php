<?php

use App\Http\Middleware\EnsureUserIsActive;
use Illuminate\Support\Facades\Route;
use Modules\Sessions\Http\Controllers\PosSessionApiController;

Route::middleware(['auth:sanctum', EnsureUserIsActive::class, 'permission:pos.sell'])->prefix('pos')->name('pos.')->group(function () {
    Route::post('registers/{posConfig}/sessions', [PosSessionApiController::class, 'open'])->name('sessions.open');
    Route::get('sessions/{session}/report', [PosSessionApiController::class, 'report'])->name('sessions.report');
    Route::post('sessions/{session}/cash-moves', [PosSessionApiController::class, 'cashMove'])->name('sessions.cash-moves');
    Route::post('heartbeat', [PosSessionApiController::class, 'heartbeat'])->name('heartbeat');
    Route::post('sessions/{session}/close', [PosSessionApiController::class, 'close'])->middleware('permission:pos.close_session')->name('sessions.close');
});
