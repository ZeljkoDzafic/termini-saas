<?php

use App\Http\Controllers\Api\PublicBookingController;
use Illuminate\Support\Facades\Route;

Route::prefix('public/{slug}')->middleware('throttle:60,1')->group(function () {
    Route::get('/', [PublicBookingController::class, 'organization']);
    Route::get('/slots', [PublicBookingController::class, 'slots']);
    Route::post('/bookings', [PublicBookingController::class, 'book'])->middleware('throttle:20,1');
});
