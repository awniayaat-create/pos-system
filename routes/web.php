<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\PinController;
use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', fn () => redirect()->route(auth()->check() ? 'dashboard' : 'login'));

Route::post('/locale', LocaleController::class)->name('locale.update');

Route::middleware('auth')->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');

    Route::post('/pos/pin/approve', [PinController::class, 'approve'])->middleware('throttle:20,1')->name('pos.pin.approve');
    Route::post('/pos/pin/cashier', [PinController::class, 'cashier'])->middleware('throttle:20,1')->name('pos.pin.cashier');

    Route::get('/ui-kit', fn () => Inertia::render('UiKit'))->middleware('permission:settings.manage')->name('ui-kit');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';
