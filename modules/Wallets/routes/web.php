<?php

use Illuminate\Support\Facades\Route;
use Modules\Wallets\Http\Controllers\WalletController;
use Modules\Wallets\Services\Gateways;

Route::middleware('auth')->group(fn () => require __DIR__.'/pos.php');
Route::get('wallets/{provider}/return', [WalletController::class, 'back'])->whereIn('provider', Gateways::PROVIDERS)->middleware('throttle:30,1')->name('wallets.return');
