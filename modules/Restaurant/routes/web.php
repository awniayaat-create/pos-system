<?php

use Illuminate\Support\Facades\Route;
use Modules\Restaurant\Http\Controllers\KitchenController;
use Modules\Restaurant\Http\Controllers\SetupController;
use Modules\Restaurant\Http\Controllers\WaiterController;

Route::middleware('auth')->group(function () {
    Route::prefix('admin/restaurant')->name('admin.restaurant.')->middleware('permission:restaurant.manage')->group(function () {
        Route::get('floors', [SetupController::class, 'floors'])->name('floors');
        Route::post('floors', [SetupController::class, 'saveFloor'])->name('floors.store');
        Route::put('floors/{floor}', [SetupController::class, 'saveFloor'])->name('floors.update');
        Route::delete('floors/{floor}', [SetupController::class, 'deleteFloor'])->name('floors.destroy');
        Route::put('floors/{floor}/layout', [SetupController::class, 'saveLayout'])->name('floors.layout');

        Route::get('stations', [SetupController::class, 'stations'])->name('stations');
        Route::post('stations', [SetupController::class, 'saveStation'])->name('stations.store');
        Route::put('stations/{station}', [SetupController::class, 'saveStation'])->name('stations.update');
        Route::delete('stations/{station}', [SetupController::class, 'deleteStation'])->name('stations.destroy');

        Route::get('options', [SetupController::class, 'options'])->name('options');
        Route::post('options', [SetupController::class, 'saveOptionGroup'])->name('options.store');
        Route::put('options/{group}', [SetupController::class, 'saveOptionGroup'])->name('options.update');
        Route::delete('options/{group}', [SetupController::class, 'deleteOptionGroup'])->name('options.destroy');
    });

    Route::middleware('permission:restaurant.serve')->group(function () {
        Route::get('waiter', [WaiterController::class, 'index'])->name('waiter.index');
    });

    Route::prefix('kitchen')->name('kitchen.')->middleware('permission:kitchen.view')->group(function () {
        Route::get('/', [KitchenController::class, 'index'])->name('index');
        Route::get('tickets', [KitchenController::class, 'tickets'])->name('tickets');
        Route::post('tickets/{kitchenTicket}/state', [KitchenController::class, 'state'])->name('state');
        Route::post('tickets/{kitchenTicket}/items/{index}', [KitchenController::class, 'item'])->whereNumber('index')->name('item');
    });
});

require __DIR__.'/tickets.php';
