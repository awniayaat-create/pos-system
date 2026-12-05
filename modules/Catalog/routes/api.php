<?php

use App\Http\Middleware\EnsureUserIsActive;
use Illuminate\Support\Facades\Route;
use Modules\Catalog\Http\Controllers\AvailabilityController;

Route::middleware(['auth:sanctum', EnsureUserIsActive::class, 'permission:products.availability'])
    ->post('products/{product}/availability', AvailabilityController::class)->name('products.availability');
