<?php

declare(strict_types=1);

use App\Http\Controllers\Public\PracticeProfileController;
use Illuminate\Support\Facades\Route;

// T805 (`.specify/specs/001-core-platform/contracts/openapi.yaml`
// "/public/practices/{slug}"): javni profil lokacije po public_slug. Namjerno bez auth/tenant
// middleware-a — dio je javnog direktorijuma i mora biti dostupan anonimno (isto obrazlozenje
// kao ostali "/public/*" endpointi).
//
// Ovaj fajl NIJE ukljucen u routes/api.php (van naseg opsega po uputstvu orkestratora) — orkestrator
// ga uvodi centralno, npr. sa `require __DIR__.'/public/practice-profile.php';` u routes/api.php.
//
// T806: isti obrazac kao /public/practices — vec public_listed/verified profil, smije nositi
// Cache-Control: public, max-age=60 (docs/agents/RECIPES.md "Recept: novi javni endpoint" tacka 3).
Route::get('/public/practices/{slug}', [PracticeProfileController::class, 'show'])
    ->middleware(['throttle:public', 'cache.control:public, max-age=60']);
