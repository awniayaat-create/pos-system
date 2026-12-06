<?php

use Illuminate\Support\Facades\Route;
use Modules\Reports\Http\Controllers\ReportController;

Route::middleware(['auth', 'permission:reports.view'])->prefix('admin/reports')->name('admin.reports.')->group(function () {
    Route::get('sales', [ReportController::class, 'sales'])->name('sales');
    Route::get('sales.csv', [ReportController::class, 'salesCsv'])->name('sales.csv');
    Route::get('products', [ReportController::class, 'products'])->name('products');
    Route::get('products.csv', [ReportController::class, 'productsCsv'])->name('products.csv');
    Route::get('taxes', [ReportController::class, 'taxes'])->name('taxes');
    Route::get('accounting.xlsx', [ReportController::class, 'accounting'])->name('accounting');
});
