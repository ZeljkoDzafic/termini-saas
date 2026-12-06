<?php

use App\Http\Controllers\Api\PublicBookingController;
use Illuminate\Support\Facades\Route;

Route::prefix('public/{slug}')->group(function () {
    Route::get('/', [PublicBookingController::class, 'organization']);
    Route::get('/slots', [PublicBookingController::class, 'slots']);
    Route::post('/bookings', [PublicBookingController::class, 'book']);
});
