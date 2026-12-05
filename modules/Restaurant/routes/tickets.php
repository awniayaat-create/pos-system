<?php

use Illuminate\Support\Facades\Route;
use Modules\Restaurant\Http\Controllers\TicketController;

// Shared by the web screens (session) and apps (routes/api.php, Sanctum).
$tickets = function () {
    Route::get('floor/{config}', [TicketController::class, 'floor'])->whereNumber('config')->name('floor');
    Route::get('tickets/{uuid}', [TicketController::class, 'show'])->name('tickets.show');
    Route::put('tickets/{uuid}', [TicketController::class, 'save'])->name('tickets.save');
    Route::post('tickets/{uuid}/move', [TicketController::class, 'move'])->name('tickets.move');
    Route::post('tickets/{uuid}/merge', [TicketController::class, 'merge'])->name('tickets.merge');
    Route::post('tickets/{uuid}/split', [TicketController::class, 'split'])->name('tickets.split');
    Route::delete('tickets/{uuid}', [TicketController::class, 'cancel'])->name('tickets.cancel');
};

if (! ($api ?? false)) {
    Route::middleware(['auth', 'permission:restaurant.serve'])->prefix('pos/restaurant')->name('pos.restaurant.')->group($tickets);
} else {
    Route::middleware('permission:restaurant.serve')->prefix('pos/restaurant')->name('pos.restaurant.')->group($tickets);
}
