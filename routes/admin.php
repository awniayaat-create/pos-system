<?php

use App\Http\Controllers\Admin\ActivityLogController;
use App\Http\Controllers\Admin\ModuleController;
use App\Http\Controllers\Admin\PhotoController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\SettingController;
use App\Http\Controllers\Admin\UserController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('admin')->name('admin.')->group(function () {
    Route::middleware('permission:users.manage')->group(function () {
        Route::get('users', [UserController::class, 'index'])->name('users.index');
        Route::post('users', [UserController::class, 'store'])->name('users.store');
        Route::put('users/{user}', [UserController::class, 'update'])->name('users.update');
    });

    Route::middleware('permission:roles.manage')->group(function () {
        Route::get('roles', [RoleController::class, 'index'])->name('roles.index');
        Route::put('roles', [RoleController::class, 'update'])->name('roles.update');
    });

    Route::middleware('permission:settings.manage')->group(function () {
        Route::get('modules', [ModuleController::class, 'index'])->name('modules.index');
        Route::put('modules/{module}', [ModuleController::class, 'update'])->name('modules.update');
        Route::get('settings', [SettingController::class, 'index'])->name('settings.index');
        Route::put('settings', [SettingController::class, 'update'])->name('settings.update');
        Route::get('photos', [PhotoController::class, 'index'])->name('photos.index');
        Route::post('photos/google', [PhotoController::class, 'configure'])->name('photos.configure');
        Route::post('photos/google/connect', [PhotoController::class, 'connect'])->name('photos.connect');
        Route::get('photos/google/callback', [PhotoController::class, 'callback'])->name('photos.callback');
        Route::delete('photos/google', [PhotoController::class, 'disconnect'])->name('photos.disconnect');
        Route::put('photos/cdn', [PhotoController::class, 'cdn'])->name('photos.cdn');
        Route::put('photos/backup', [PhotoController::class, 'backup'])->name('photos.backup');
        Route::post('photos/send', [PhotoController::class, 'sendAll'])->name('photos.send');
    });

    Route::get('activity', [ActivityLogController::class, 'index'])->middleware('permission:activity.view')->name('activity.index');
});
