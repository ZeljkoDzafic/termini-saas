<?php

declare(strict_types=1);

use App\Http\Controllers\Public\EmergencyNearbyController;
use Illuminate\Support\Facades\Route;

// T902/T903 (`.specify/specs/001-core-platform/contracts/openapi.yaml`
// "/public/emergency/nearby", Ustav §8): hitni kontakt mora biti dostupan bez prijave, bez
// izuzetka — namjerno bez auth/tenant middleware-a, isto obrazlozenje kao ostali "/public/*"
// endpointi. Blazi rate limit za ovaj endpoint (kontrakt ga trazi jer je blokiranje hitnog
// zahtjeva sigurnosni rizik) se dodaje centralno zajedno sa ostalim javnim endpointima, van
// opsega ovog fajla.
//
// Ovaj fajl NIJE ukljucen u routes/api.php (van naseg opsega po uputstvu orkestratora) —
// orkestrator ga uvodi centralno, npr. sa `require __DIR__.'/public/emergency.php';` u
// routes/api.php.
//
// T806: "throttle:public-emergency" (blazi limit, 120/min po IP — blokiranje hitnog zahtjeva je
// sigurnosni rizik) + eksplicitan "no-store" (dezurstvo se mijenja cesce nego bilo koji kes bi
// dozvolio; pogresno kesiran "trenutno dezuran" status je sigurnosni rizik, ne UX detalj).
Route::get('/public/emergency/nearby', [EmergencyNearbyController::class, 'index'])
    ->middleware(['throttle:public-emergency', 'cache.control:no-store']);
