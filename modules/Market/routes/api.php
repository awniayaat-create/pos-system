<?php

use App\Http\Middleware\EnsureUserIsActive;
use Illuminate\Support\Facades\Route;
use Modules\Market\Http\Controllers\AccountController;
use Modules\Market\Http\Controllers\AuthController;
use Modules\Market\Http\Controllers\BrowseController;
use Modules\Market\Http\Controllers\CareController;
use Modules\Market\Http\Controllers\OrderController;
use Modules\Market\Http\Controllers\PartnerController;
use Modules\Market\Http\Controllers\ServiceController;
use Modules\Market\Http\Middleware\AuthenticateAccount;
use Modules\Market\Http\Middleware\MarketOpen;

// Limits are per address, and many phones share one on mobile networks: they are wide here, and signing in is also
// limited per number (AuthController). Each has its own name, or browsing would use up the orders' limit.
// The customers' app. Guests browse and fill a cart; ordering needs an account (its own tokens, never a staff one).
Route::prefix('market')->name('market.')->middleware([MarketOpen::class, 'throttle:600,1,market'])->group(function () {
    Route::prefix('auth')->name('auth.')->middleware('throttle:30,1,market-auth')->group(function () {
        Route::post('code', [AuthController::class, 'code'])->name('code');
        Route::post('register', [AuthController::class, 'register'])->name('register');
        Route::post('login', [AuthController::class, 'login'])->name('login');
        Route::post('reset', [AuthController::class, 'reset'])->name('reset');
    });

    Route::middleware(AuthenticateAccount::class.':optional')->group(function () {
        Route::get('home', [BrowseController::class, 'home'])->name('home');
        Route::get('search', [BrowseController::class, 'search'])->name('search');
        Route::get('stores/{store}', [BrowseController::class, 'show'])->whereNumber('store')->name('stores.show');
        Route::post('stores/{store}/quote', [OrderController::class, 'quote'])->whereNumber('store')->name('quote');
        Route::get('wheel', [ServiceController::class, 'wheel'])->name('wheel');
        Route::get('points', [ServiceController::class, 'points'])->name('points');
        Route::get('workers', [ServiceController::class, 'workers'])->name('workers.index');
        Route::post('errands/quote', [OrderController::class, 'errandQuote'])->name('errands.quote');
    });

    Route::middleware(AuthenticateAccount::class)->group(function () {
        Route::get('me', [AuthController::class, 'me'])->name('me');
        Route::put('me', [AuthController::class, 'update'])->name('me.update');
        Route::delete('me', [AuthController::class, 'destroy'])->name('me.destroy');
        Route::post('logout', [AuthController::class, 'logout'])->name('logout');
        Route::post('wheel/spin', [ServiceController::class, 'spin'])->name('wheel.spin');
        Route::post('points/redeem', [ServiceController::class, 'redeem'])->name('points.redeem');
        // A number at a time, so the list cannot be copied off.
        Route::post('workers/{worker}/contact', [ServiceController::class, 'contact'])->whereNumber('worker')->middleware('throttle:40,60,market-contact')->name('workers.contact');
        Route::post('workers/{worker}/report', [ServiceController::class, 'report'])->whereNumber('worker')->name('workers.report');
        Route::get('worker', [ServiceController::class, 'profile'])->name('worker.show');
        Route::put('worker', [ServiceController::class, 'saveProfile'])->name('worker.save');
        Route::delete('worker', [ServiceController::class, 'destroyProfile'])->name('worker.destroy');
        Route::get('applications', [ServiceController::class, 'applications'])->name('applications.index');
        Route::post('applications', [ServiceController::class, 'apply'])->middleware('throttle:20,60,market-apply')->name('applications.store');
        Route::post('addresses', [AccountController::class, 'storeAddress'])->name('addresses.store');
        Route::put('addresses/{address}', [AccountController::class, 'updateAddress'])->whereNumber('address')->name('addresses.update');
        Route::post('addresses/{address}/default', [AccountController::class, 'defaultAddress'])->whereNumber('address')->name('addresses.default');
        Route::delete('addresses/{address}', [AccountController::class, 'destroyAddress'])->whereNumber('address')->name('addresses.destroy');
        Route::post('stores/{store}/favorite', [AccountController::class, 'favorite'])->whereNumber('store')->name('favorite');
        Route::post('stores/{store}/orders', [OrderController::class, 'store'])->whereNumber('store')->middleware('throttle:30,1,market-order')->name('orders.store');
        Route::post('errands', [OrderController::class, 'errand'])->middleware('throttle:30,1,market-order')->name('errands.store');
        Route::get('orders', [OrderController::class, 'index'])->name('orders.index');
        Route::get('orders/{uuid}', [OrderController::class, 'show'])->whereUuid('uuid')->name('orders.show');
        Route::post('orders/{uuid}/cancel', [OrderController::class, 'cancel'])->whereUuid('uuid')->name('orders.cancel');
        Route::post('orders/{uuid}/rate', [OrderController::class, 'rate'])->whereUuid('uuid')->name('orders.rate');
        Route::post('orders/{uuid}/problem', [CareController::class, 'problem'])->whereUuid('uuid')->middleware('throttle:20,60,market-problem')->name('orders.problem');
        Route::post('orders/{uuid}/repeat/quote', [CareController::class, 'repeatQuote'])->whereUuid('uuid')->name('repeats.quote');
        Route::post('orders/{uuid}/repeat', [CareController::class, 'storeRepeat'])->whereUuid('uuid')->name('repeats.store');
        Route::get('repeats', [CareController::class, 'repeats'])->name('repeats.index');
        Route::put('repeats/{repeat}', [CareController::class, 'updateRepeat'])->whereNumber('repeat')->name('repeats.update');
        Route::delete('repeats/{repeat}', [CareController::class, 'destroyRepeat'])->whereNumber('repeat')->name('repeats.destroy');
        Route::get('notices', [CareController::class, 'notices'])->name('notices.index');
        Route::post('notices/read', [CareController::class, 'readNotices'])->name('notices.read');
        Route::get('invite', [CareController::class, 'invite'])->name('invite');
    });
});

// The partners' app: restaurant staff, signed in as users of the system. (Drivers: modules/Delivery/routes/api.php.)
Route::middleware(['auth:sanctum', EnsureUserIsActive::class, 'permission:market.store'])->prefix('partner')->name('partner.')->group(function () {
    Route::get('/', [PartnerController::class, 'index'])->name('index');
    Route::post('orders/{uuid}/{action}', [PartnerController::class, 'move'])->whereUuid('uuid')->name('orders.move');
    Route::post('stores/{store}/pause', [PartnerController::class, 'pause'])->whereNumber('store')->name('stores.pause');
    Route::get('stores/{store}/menu', [PartnerController::class, 'menu'])->whereNumber('store')->name('stores.menu');
    Route::post('stores/{store}/products/{product}/availability', [PartnerController::class, 'availability'])->whereNumber(['store', 'product'])->name('stores.availability');
});
