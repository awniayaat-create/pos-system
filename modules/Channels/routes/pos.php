<?php

use Illuminate\Support\Facades\Route;
use Modules\Channels\Http\Controllers\PosChannelController;

// Shared by web (session) and /api/v1 (Sanctum): the cashier screen's delivery board.
Route::middleware('permission:channels.handle')->prefix('pos/channels')->name('pos.channels.')->group(function () {
    Route::get('orders', [PosChannelController::class, 'index'])->name('orders');
    Route::post('{channel}/pause', [PosChannelController::class, 'pause'])->whereNumber('channel')->name('pause');
    Route::post('orders/{channelOrder:uuid}/{action}', [PosChannelController::class, 'move'])
        ->whereIn('action', ['accept', 'ready', 'out', 'delivered', 'cancel'])->name('move');
});
