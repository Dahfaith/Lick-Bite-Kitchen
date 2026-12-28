<?php

use Illuminate\Support\Facades\Route;

// Pitch & Thread Storefront — bound to APP_JERSEY_SUBDOMAIN (e.g. jerseys.lickandbite.test)
Route::domain(config('platform.jersey_domain'))->group(function () {
    require __DIR__.'/jersey.php';
});

// Lick & Bite Kitchen Storefront, Rider Portal & Shared Account — bound to APP_MAIN_DOMAIN (e.g. lickandbite.test)
Route::domain(config('platform.main_domain'))->group(function () {
    require __DIR__.'/kitchen.php';
    require __DIR__.'/rider.php';
    require __DIR__.'/settings.php';
});
