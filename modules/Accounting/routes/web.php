<?php

use Illuminate\Support\Facades\Route;
use Modules\Accounting\Http\Controllers\AccountController;
use Modules\Accounting\Http\Controllers\BankController;
use Modules\Accounting\Http\Controllers\JournalController;
use Modules\Accounting\Http\Controllers\StatementController;

Route::middleware(['auth', 'permission:accounting.view'])->prefix('admin/accounting')->name('admin.accounting.')->group(function () {
    Route::get('statements', [StatementController::class, 'show'])->name('statements');
    Route::get('journal', [JournalController::class, 'index'])->name('journal');
    Route::get('accounts', [AccountController::class, 'index'])->name('accounts');

    Route::middleware('permission:accounting.manage')->group(function () {
        Route::post('journal', [JournalController::class, 'store'])->name('journal.store');
        Route::post('journal/{entry}/reverse', [JournalController::class, 'reverse'])->name('journal.reverse');
        Route::post('accounts', [AccountController::class, 'store'])->name('accounts.store');
        Route::put('accounts/{account}', [AccountController::class, 'update'])->name('accounts.update');
        Route::get('bank', [BankController::class, 'index'])->name('bank');
        Route::post('bank/import', [BankController::class, 'import'])->name('bank.import');
        Route::post('bank/auto', [BankController::class, 'auto'])->name('bank.auto');
        Route::put('bank/{line}', [BankController::class, 'match'])->name('bank.match');
        Route::delete('bank/{line}', [BankController::class, 'destroy'])->name('bank.destroy');
    });
});
