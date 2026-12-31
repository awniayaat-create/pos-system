<?php

use Illuminate\Support\Facades\Route;
use Modules\Market\Http\Controllers\AdminController;
use Modules\Market\Http\Controllers\PhotoCreditsController;
use Modules\Market\Http\Controllers\SellerAdminController;
use Modules\Market\Http\Controllers\SellerController;
use Modules\Market\Http\Controllers\ServicesAdminController;

Route::get('downloads/menu-template.xlsx', [SellerController::class, 'template'])->name('market.menu-template');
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
    Route::get('services', [ServicesAdminController::class, 'index'])->name('services');
    Route::post('services/applications/{application}', [ServicesAdminController::class, 'application'])->name('applications.move');
    Route::post('services/applications/{application}/accept', [ServicesAdminController::class, 'accept'])->name('applications.accept');
    Route::post('services/workers/{worker}', [ServicesAdminController::class, 'worker'])->name('workers.move');
    Route::delete('services/workers/{worker}', [ServicesAdminController::class, 'destroyWorker'])->name('workers.destroy');
    Route::prefix('sellers')->name('sellers.')->controller(SellerAdminController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('approve', 'approve')->name('approve');
        Route::post('changes/{change}/reject', 'reject')->name('reject');
        Route::get('{store}', 'show')->whereNumber('store')->name('show');
        Route::put('{store}', 'update')->whereNumber('store')->name('update');
        Route::post('{store}/open', 'open')->whereNumber('store')->name('open');
        Route::post('{store}/dues', 'dues')->whereNumber('store')->name('dues');
        Route::get('{store}/statement.xlsx', 'statement')->whereNumber('store')->name('statement');
        Route::post('{store}/import', 'import')->whereNumber('store')->name('import');
        Route::post('{store}/link', 'link')->whereNumber('store')->name('link');
        Route::delete('{store}/link', 'unlink')->whereNumber('store')->name('unlink');
        Route::post('{store}/access/{user}', 'access')->whereNumber('store')->name('access');
    });
    Route::post('services/problems/{problem}', [ServicesAdminController::class, 'answerProblem'])->name('problems.answer');
    Route::get('services/problems/{problem}/photo', [ServicesAdminController::class, 'problemPhoto'])->name('problems.photo');
    Route::post('services/prizes/{prize?}', [ServicesAdminController::class, 'savePrize'])->whereNumber('prize')->name('prizes.save');
    Route::delete('services/prizes/{prize}', [ServicesAdminController::class, 'destroyPrize'])->name('prizes.destroy');
});
