<?php

use App\Http\Middleware\EnsureUserIsActive;
use Illuminate\Support\Facades\Route;
use Modules\Serials\Http\Controllers\SerialController;

Route::middleware(['auth:sanctum', EnsureUserIsActive::class, 'permission:pos.sell'])->group(function () {
    Route::get('pos/serials/lookup', [SerialController::class, 'lookup'])->name('pos.serials.lookup');
});
