<?php

use App\Http\Controllers\AppScreenController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DownloadsController;
use App\Http\Controllers\HelpController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\ManagerController;
use App\Http\Controllers\Offline\ActivationController;
use App\Http\Controllers\PinController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SubscriptionController;
use App\Http\Controllers\Vendor\ShopController;
use App\Http\Controllers\Vendor\SignupController;
use App\Models\Setting;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', fn () => redirect()->route(auth()->check() ? 'dashboard' : 'login'));

Route::post('/locale', LocaleController::class)->name('locale.update');

// The apps (Windows, Android, iPhone) and the offline edition, for anyone.
Route::get('/download', DownloadsController::class)->name('downloads');

// The Nuqta app opens a screen here with a signed link from /api/v1/app/link.
Route::get('/app/open', [AppScreenController::class, 'open'])->middleware('throttle:30,1')->name('app.open');

Route::middleware('auth')->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::get('/help', HelpController::class)->name('help');
    Route::get('/manager', [ManagerController::class, 'page'])->middleware('permission:manager.app')->name('manager');
    Route::get('/manager/data', [ManagerController::class, 'data'])->middleware('permission:manager.app')->name('manager.data');

    Route::post('/pos/pin/approve', [PinController::class, 'approve'])->middleware('throttle:20,1')->name('pos.pin.approve');
    Route::post('/pos/pin/cashier', [PinController::class, 'cashier'])->middleware('throttle:20,1')->name('pos.pin.cashier');

    Route::get('/ui-kit', fn () => Inertia::render('UiKit'))->middleware('permission:settings.manage')->name('ui-kit');

    Route::get('/subscription', [SubscriptionController::class, 'show'])->name('subscription');
    Route::post('/subscription', [SubscriptionController::class, 'store'])->middleware('throttle:10,1')->name('subscription.store');

    // The vendor's server only (SUBSCRIPTION_VENDOR): shops that signed up and their codes.
    Route::middleware('permission:subscription.vendor')->prefix('admin/shops')->name('admin.shops.')->group(function () {
        Route::get('/', [ShopController::class, 'index'])->name('index');
        Route::put('{shop}', [ShopController::class, 'update'])->name('update');
        Route::post('{shop}/code', [ShopController::class, 'issue'])->middleware('throttle:30,1')->name('issue');
    });

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

// The vendor's public sign-up page for new shops (SUBSCRIPTION_VENDOR only).
Route::get('/signup', [SignupController::class, 'show'])->name('signup');
Route::post('/signup', [SignupController::class, 'store'])->middleware('throttle:5,10')->name('signup.store');

// The offline edition's activation page; see EnsureOfflineActivated.
Route::get('/activate', [ActivationController::class, 'show'])->name('offline.activate');
Route::post('/activate', [ActivationController::class, 'store'])->middleware('throttle:10,1');

// The shop's name and logo for the offline edition's Wi-Fi page (/setup).
Route::get('/brand.json', fn () => response()->json([
    'name' => Setting::get('company.name', config('app.name')),
    'logo' => null,
]));

require __DIR__.'/auth.php';
