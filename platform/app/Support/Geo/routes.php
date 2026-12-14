<?php

use App\Support\Geo\Http\GeoController;
use Illuminate\Support\Facades\Route;

// Public, read-only reference data. No session/CSRF/tenant middleware on purpose; rate limited by the 'geo' limiter.
Route::middleware(array_merge(['throttle:geo'], (array) config('geo.route.middleware', [])))
    ->prefix(config('geo.route.prefix', 'geo'))
    ->group(function () {
        Route::get('cities', [GeoController::class, 'cities'])->name('geo-data.cities');
        Route::get('countries', [GeoController::class, 'countries'])->name('geo-data.countries');
    });
