<?php

declare(strict_types=1);

use App\Domain\Integration\ApiKeyService;
use App\Http\Controllers\Api\Integration\IntegrationController;
use Illuminate\Support\Facades\Route;

// Integracioni API biznisa (port iz dental-saas PX-43): autentikacija API kljucem biznisa (`api.key:<dozvola>`),
// ne Sanctum tokenom i ne sesijom. Kljuc vezuje zahtjev za JEDNU organizaciju; rate limit je po
// kljucu, a `throttle:public` po IP-u usporava pogadjanje kljuceva. Ugovor: contracts/openapi.yaml.
Route::middleware('throttle:public')->prefix('integration')->name('integration.')->group(function (): void {
    Route::get('/locations', [IntegrationController::class, 'locations'])
        ->middleware('api.key:'.ApiKeyService::SCOPE_LOCATIONS)->name('locations');
    Route::get('/appointments', [IntegrationController::class, 'appointments'])
        ->middleware('api.key:'.ApiKeyService::SCOPE_APPOINTMENTS)->name('appointments');
});
