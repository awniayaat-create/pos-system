<?php

use Illuminate\Support\Facades\Route;
use Modules\WameedLink\Http\Controllers\LinkController;

Route::middleware(['auth', 'permission:wameed.link'])->prefix('admin/wameed-link')->name('admin.wameed-link.')->controller(LinkController::class)->group(function () {
    Route::get('/', 'show')->name('show');
    Route::post('/', 'connect')->middleware('throttle:10,1')->name('connect');
    Route::put('/', 'update')->name('update');
    Route::delete('/', 'disconnect')->name('disconnect');
    Route::post('run', 'run')->middleware('throttle:10,1')->name('run');
});
