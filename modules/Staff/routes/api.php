<?php

use App\Http\Middleware\EnsureUserIsActive;
use Illuminate\Support\Facades\Route;
use Modules\Staff\Http\Controllers\AttendanceController;

Route::middleware(['auth:sanctum', EnsureUserIsActive::class, 'permission:pos.sell'])->group(function () {
    Route::post('pos/attendance/clock', [AttendanceController::class, 'clock'])->name('pos.attendance.clock');
});
