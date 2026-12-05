<?php

use Illuminate\Support\Facades\Route;
use Modules\Loyalty\Http\Controllers\GiftCardController;
use Modules\Loyalty\Http\Controllers\MemberController;
use Modules\Loyalty\Http\Controllers\PosLoyaltyController;

Route::middleware('auth')->group(function () {
    Route::prefix('admin/loyalty')->name('admin.loyalty.')->middleware('permission:loyalty.view')->group(function () {
        Route::get('members', [MemberController::class, 'index'])->name('members');
        Route::get('members/{customer}/history', [MemberController::class, 'history'])->whereNumber('customer')->name('members.history');
        Route::get('customers', [MemberController::class, 'searchCustomers'])->name('customers');
        Route::post('members/{customer}/adjust', [MemberController::class, 'adjust'])->whereNumber('customer')->middleware('permission:loyalty.adjust')->name('members.adjust');

        Route::get('cards', [GiftCardController::class, 'index'])->name('cards');
        Route::get('cards/{card}', [GiftCardController::class, 'show'])->name('cards.show');
        Route::post('cards', [GiftCardController::class, 'store'])->middleware('permission:giftcards.issue')->name('cards.store');
        Route::put('cards/{card}', [GiftCardController::class, 'update'])->middleware('permission:giftcards.issue')->name('cards.update');
        Route::post('cards/{card}/adjust', [GiftCardController::class, 'adjust'])->middleware('permission:giftcards.issue')->name('cards.adjust');
    });

    Route::middleware('permission:pos.sell')->prefix('pos/loyalty')->name('pos.loyalty.')->group(function () {
        Route::get('cards/{code}', [PosLoyaltyController::class, 'card'])->name('card');
        Route::get('customers/{customer}', [PosLoyaltyController::class, 'points'])->whereNumber('customer')->name('points');
    });
});
