<?php

use Illuminate\Support\Facades\Route;
use Modules\Wallets\Http\Controllers\WalletController;

Route::middleware('auth')->group(fn () => require __DIR__.'/pos.php');
Route::get('wallets/zaincash/return', [WalletController::class, 'back'])->middleware('throttle:30,1')->name('wallets.zaincash.return');
