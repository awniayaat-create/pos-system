<?php

use App\Http\Controllers\Api\TokenController;
use App\Http\Controllers\AppScreenController;
use App\Http\Controllers\ManagerController;
use App\Http\Middleware\EnsureUserIsActive;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Core API. Each module adds its own routes under /api/v1 from modules/<Name>/routes/api.php.
Route::post('auth/token', [TokenController::class, 'store'])->middleware('throttle:10,1')->name('api.v1.auth.token');

Route::middleware(['auth:sanctum', EnsureUserIsActive::class])->group(function () {
    Route::delete('auth/token', [TokenController::class, 'destroy'])->name('api.v1.auth.logout');
    Route::get('manager', [ManagerController::class, 'data'])->middleware('permission:manager.app')->name('api.v1.manager');
    // The Nuqta app (Android, iPhone, Windows): screens and signed links for its web view.
    Route::get('app/screens', [AppScreenController::class, 'index'])->name('api.v1.app.screens');
    Route::post('app/link', [AppScreenController::class, 'link'])->middleware('throttle:60,1')->name('api.v1.app.link');
    Route::get('me', fn (Request $request) => $request->user()->only(['id', 'name', 'email', 'role', 'locale']))->name('api.v1.me');
});
