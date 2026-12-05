<?php

use Illuminate\Support\Facades\Route;
use Modules\BranchSync\Http\Controllers\BranchController;
use Modules\BranchSync\Http\Controllers\ConnectionController;

Route::middleware('auth')->prefix('admin')->name('admin.')->group(function () {
    // Head office: the branches that report here.
    Route::prefix('branches')->name('branches.')->middleware('permission:branches.view')->group(function () {
        Route::get('/', [BranchController::class, 'index'])->name('index');
        Route::get('{branch}', [BranchController::class, 'show'])->whereNumber('branch')->name('show');
        Route::middleware('permission:branches.manage')->group(function () {
            Route::post('/', [BranchController::class, 'store'])->name('store');
            Route::put('{branch}', [BranchController::class, 'update'])->whereNumber('branch')->name('update');
            Route::post('{branch}/token', [BranchController::class, 'renewToken'])->whereNumber('branch')->name('token');
        });
    });

    // Branch: the link to head office.
    Route::prefix('branch-sync')->name('branch-sync.')->middleware('permission:branches.manage')->group(function () {
        Route::get('/', [ConnectionController::class, 'show'])->name('show');
        Route::put('/', [ConnectionController::class, 'update'])->name('update');
        Route::post('run', [ConnectionController::class, 'run'])->middleware('throttle:10,1')->name('run');
    });
});
