<?php

use App\Http\Controllers\Rider\RiderDeliveryController;
use Illuminate\Support\Facades\Route;

Route::prefix('rider')
    ->name('rider.')
    ->middleware(['auth'])
    ->group(function () {
        Route::get('/', [RiderDeliveryController::class, 'index'])->name('home');
        Route::patch('/availability', [RiderDeliveryController::class, 'toggleAvailability'])
            ->name('availability.toggle');
        Route::get('/deliveries/{assignment}', [RiderDeliveryController::class, 'show'])
            ->name('deliveries.show');
        Route::patch('/deliveries/{assignment}/status', [RiderDeliveryController::class, 'updateStatus'])
            ->name('deliveries.status');
        Route::post('/deliveries/{assignment}/location', [RiderDeliveryController::class, 'storeLocation'])
            ->middleware('throttle:12,1')
            ->name('deliveries.location');
    });
