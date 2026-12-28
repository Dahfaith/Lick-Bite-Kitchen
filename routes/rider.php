<?php

use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::prefix('rider')->name('rider.')->group(function () {
    Route::get('/', function () {
        return Inertia::render('rider/home');
    })->name('home');
});
