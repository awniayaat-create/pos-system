<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Core API. Each module adds its own routes under /api/v1 from modules/<Name>/routes/api.php.
Route::middleware('auth:sanctum')->get('/me', fn (Request $request) => $request->user()->only(['id', 'name', 'email', 'role', 'locale']))->name('api.v1.me');
