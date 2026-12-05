<?php

use Illuminate\Support\Facades\Route;
use Modules\Channels\Http\Controllers\ChannelController;

Route::middleware('auth')->group(function () {
    require __DIR__.'/pos.php';

    Route::middleware('permission:channels.manage')->prefix('admin/channels')->name('admin.channels.')->group(function () {
        Route::get('/', [ChannelController::class, 'index'])->name('index');
        Route::post('/', [ChannelController::class, 'store'])->name('store');
        Route::put('{channel}', [ChannelController::class, 'update'])->name('update');
        Route::post('{channel}/key', [ChannelController::class, 'key'])->name('key');
    });
});
