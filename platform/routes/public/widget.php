<?php

declare(strict_types=1);

use App\Http\Controllers\Public\BookingWidgetController;
use Illuminate\Support\Facades\Route;

// Spec 002 PX-19: podaci za widget na sajtu ordinacije. Javni, neautentikovan, samo citanje
// onoga sto je vec na javnom profilu; CORS po registrovanom origin-u (vidi kontroler). Isti
// "throttle:public" limit kao /public/slots.
Route::get('/public/widget/{slug}', BookingWidgetController::class)
    ->middleware('throttle:public')
    ->name('public.widget');
