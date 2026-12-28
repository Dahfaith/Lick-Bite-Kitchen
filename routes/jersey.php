<?php

use App\Http\Controllers\Jersey\CartController;
use App\Http\Controllers\Jersey\CatalogueController;
use App\Http\Controllers\Jersey\CheckoutController;
use App\Http\Controllers\Jersey\OrderTrackingController;
use Illuminate\Support\Facades\Route;

Route::get('/', [CatalogueController::class, 'home'])->name('jersey.home');
Route::get('/shop', [CatalogueController::class, 'index'])->name('jersey.shop');
Route::get('/products/{slug}', [CatalogueController::class, 'show'])->name('jersey.product.show');

// Jersey Cart (isolated to Pitch & Thread)
Route::post('/cart/items', [CartController::class, 'store'])->name('jersey.cart.store');
Route::patch('/cart/items/{cartItem}', [CartController::class, 'update'])->name('jersey.cart.update');
Route::delete('/cart/items/{cartItem}', [CartController::class, 'destroy'])->name('jersey.cart.destroy');

// Jersey Checkout & Paystack server-side callback
Route::get('/checkout', [CheckoutController::class, 'show'])->name('jersey.checkout.show');
Route::post('/checkout', [CheckoutController::class, 'store'])
    ->middleware('throttle:20,1')
    ->name('jersey.checkout.store');
Route::get('/payments/paystack/callback/{token}', [CheckoutController::class, 'paystackCallback'])
    ->name('jersey.payment.callback');

// Order Tracking & Authenticated Jersey Order History
Route::get('/orders/track/{token}', [OrderTrackingController::class, 'trackByToken'])
    ->name('jersey.orders.track');
Route::get('/orders/track/{token}/tracking', [OrderTrackingController::class, 'trackingByToken'])
    ->middleware('throttle:30,1')
    ->name('jersey.orders.track.live');

Route::middleware(['auth'])->group(function () {
    Route::get('/orders', [OrderTrackingController::class, 'index'])->name('jersey.orders.index');
    Route::get('/orders/{order}', [OrderTrackingController::class, 'show'])->name('jersey.orders.show');
    Route::get('/orders/{order}/tracking', [OrderTrackingController::class, 'trackingForOrder'])
        ->middleware('throttle:30,1')
        ->name('jersey.orders.tracking');
});
