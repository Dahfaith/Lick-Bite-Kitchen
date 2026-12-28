<?php

use App\Http\Controllers\Admin\ReportExportController;
use App\Http\Controllers\Kitchen\CartController;
use App\Http\Controllers\Kitchen\CheckoutController;
use App\Http\Controllers\Kitchen\MenuController;
use App\Http\Controllers\Kitchen\OrderTrackingController;
use App\Http\Controllers\Kitchen\ReservationController;
use App\Http\Controllers\Webhooks\PaystackWebhookController;
use Illuminate\Support\Facades\Route;

Route::get('/', [MenuController::class, 'home'])->name('home');
Route::get('/menu', [MenuController::class, 'index'])->name('kitchen.menu');

// Cart
Route::post('/cart/items', [CartController::class, 'store'])->name('kitchen.cart.store');
Route::patch('/cart/items/{cartItem}', [CartController::class, 'update'])->name('kitchen.cart.update');
Route::delete('/cart/items/{cartItem}', [CartController::class, 'destroy'])->name('kitchen.cart.destroy');

// Checkout & Paystack server-side callback
Route::get('/checkout', [CheckoutController::class, 'show'])->name('kitchen.checkout.show');
Route::post('/checkout', [CheckoutController::class, 'store'])
    ->middleware('throttle:20,1')
    ->name('kitchen.checkout.store');
Route::get('/payments/paystack/callback/{token}', [CheckoutController::class, 'paystackCallback'])
    ->name('kitchen.payment.callback');

// Dine-in Reservations
Route::get('/reserve', [ReservationController::class, 'create'])->name('kitchen.reserve.create');
Route::get('/reserve/slots', [ReservationController::class, 'slots'])->name('kitchen.reserve.slots');
Route::post('/reserve', [ReservationController::class, 'store'])
    ->middleware('throttle:15,1')
    ->name('kitchen.reserve.store');

// Order Tracking & Authenticated Order History
Route::get('/orders/track/{token}', [OrderTrackingController::class, 'trackByToken'])
    ->name('kitchen.orders.track');
Route::get('/orders/track/{token}/tracking', [OrderTrackingController::class, 'trackingByToken'])
    ->middleware('throttle:30,1')
    ->name('kitchen.orders.track.live');

Route::middleware(['auth'])->group(function () {
    Route::get('/orders', [OrderTrackingController::class, 'index'])->name('kitchen.orders.index');
    Route::get('/orders/{order}', [OrderTrackingController::class, 'show'])->name('kitchen.orders.show');
    Route::get('/orders/{order}/tracking', [OrderTrackingController::class, 'trackingForOrder'])
        ->middleware('throttle:30,1')
        ->name('kitchen.orders.tracking');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'dashboard')->name('dashboard');
});

// Admin Scoped CSV Report Exports (enforces reports.view + branch/business isolation)
Route::middleware(['auth'])->get('/admin/reports/export/{type}', ReportExportController::class)
    ->name('admin.reports.export');

// Paystack Webhook (CSRF-exempt in bootstrap/app.php, verified via HMAC-SHA512)
Route::post('/webhooks/paystack', PaystackWebhookController::class)
    ->name('webhooks.paystack');
