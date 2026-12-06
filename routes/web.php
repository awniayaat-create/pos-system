<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\ManagerController;
use App\Http\Controllers\Offline\ActivationController;
use App\Http\Controllers\PinController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SubscriptionController;
use App\Models\Setting;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', fn () => redirect()->route(auth()->check() ? 'dashboard' : 'login'));

Route::post('/locale', LocaleController::class)->name('locale.update');

Route::middleware('auth')->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::get('/manager', [ManagerController::class, 'page'])->middleware('permission:manager.app')->name('manager');
    Route::get('/manager/data', [ManagerController::class, 'data'])->middleware('permission:manager.app')->name('manager.data');

    Route::post('/pos/pin/approve', [PinController::class, 'approve'])->middleware('throttle:20,1')->name('pos.pin.approve');
    Route::post('/pos/pin/cashier', [PinController::class, 'cashier'])->middleware('throttle:20,1')->name('pos.pin.cashier');

    Route::get('/ui-kit', fn () => Inertia::render('UiKit'))->middleware('permission:settings.manage')->name('ui-kit');

    Route::get('/subscription', [SubscriptionController::class, 'show'])->name('subscription');
    Route::post('/subscription', [SubscriptionController::class, 'store'])->middleware('throttle:10,1')->name('subscription.store');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

// The offline edition's activation page; see EnsureOfflineActivated.
Route::get('/activate', [ActivationController::class, 'show'])->name('offline.activate');
Route::post('/activate', [ActivationController::class, 'store'])->middleware('throttle:10,1');

// The shop's name and logo for the offline edition's Wi-Fi page (/setup).
Route::get('/brand.json', fn () => response()->json([
    'name' => Setting::get('company.name', config('app.name')),
    'logo' => null,
]));

require __DIR__.'/auth.php';
