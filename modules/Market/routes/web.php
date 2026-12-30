<?php

use Illuminate\Support\Facades\Route;
use Modules\Market\Http\Controllers\AdminController;
use Modules\Market\Http\Controllers\PhotoCreditsController;

Route::get('photo-credits', PhotoCreditsController::class)->name('market.photos');

Route::middleware(['auth', 'permission:market.manage'])->prefix('admin/market')->name('admin.market.')->group(function () {
    Route::get('/', [AdminController::class, 'index'])->name('index');
    // POST for updates too: photos are sent as forms.
    Route::post('stores/{store?}', [AdminController::class, 'saveStore'])->whereNumber('store')->name('stores.save');
    Route::delete('stores/{store}', [AdminController::class, 'destroyStore'])->name('stores.destroy');
    Route::get('stores/{store}/menu', [AdminController::class, 'menu'])->name('menu');
    Route::post('products/{product}', [AdminController::class, 'saveDetails'])->whereNumber('product')->name('products.save');
    Route::post('banners/{banner?}', [AdminController::class, 'saveBanner'])->whereNumber('banner')->name('banners.save');
    Route::delete('banners/{banner}', [AdminController::class, 'destroyBanner'])->name('banners.destroy');
    Route::post('coupons/{coupon?}', [AdminController::class, 'saveCoupon'])->whereNumber('coupon')->name('coupons.save');
    Route::delete('coupons/{coupon}', [AdminController::class, 'destroyCoupon'])->name('coupons.destroy');
});
