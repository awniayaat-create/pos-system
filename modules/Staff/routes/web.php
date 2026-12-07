<?php

use Illuminate\Support\Facades\Route;
use Modules\Staff\Http\Controllers\AttendanceController;
use Modules\Staff\Http\Controllers\StaffController;

Route::middleware(['auth', 'permission:pos.sell'])->group(function () {
    Route::post('pos/attendance/clock', [AttendanceController::class, 'clock'])->name('pos.attendance.clock');
});

Route::middleware(['auth', 'permission:staff.manage'])->prefix('admin/staff')->name('admin.staff.')->group(function () {
    Route::get('/', [StaffController::class, 'index'])->name('index');
    Route::put('{user}', [StaffController::class, 'update'])->whereNumber('user')->name('update');
    Route::get('attendance', [AttendanceController::class, 'index'])->name('attendance');
    Route::post('attendance', [AttendanceController::class, 'store'])->name('attendance.store');
    Route::put('attendance/{entry}', [AttendanceController::class, 'update'])->name('attendance.update');
    Route::delete('attendance/{entry}', [AttendanceController::class, 'destroy'])->name('attendance.destroy');
});
