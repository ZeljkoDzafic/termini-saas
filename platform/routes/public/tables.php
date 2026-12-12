<?php

declare(strict_types=1);

use App\Http\Controllers\Public\PublicTableController;
use Illuminate\Support\Facades\Route;

// Spec 006: javna rezervacija stola. Neautentikovano po dizajnu (kao /public/slots i /public/widget): lokacija mora biti javna
// i imati ukljucenu rezervaciju stola; tenant kontekst postavlja servis (RunsInTenant), ne middleware. Isti "throttle:public" limit.
Route::get('/public/tables/{slug}/availability', [PublicTableController::class, 'availability'])
    ->middleware('throttle:public')
    ->name('public.tables.availability');
Route::post('/public/tables/{slug}/reservations', [PublicTableController::class, 'store'])
    ->middleware('throttle:public')
    ->name('public.tables.reserve');
Route::post('/public/tables/{slug}/waitlist', [PublicTableController::class, 'joinWaitlist'])
    ->middleware('throttle:public')
    ->name('public.tables.waitlist');
