<?php

use App\Http\Controllers\Public\PracticeSearchController;
use Illuminate\Support\Facades\Route;

// T803, contracts/openapi.yaml "/public/practices": javna, neautentikovana geo/tekstualna
// pretraga direktorijuma. Namjerno bez "tenant"/"tenant.required" middleware-a — orchestrator
// ukljucuje ovaj fajl u routes/api.php (vidi AGENTS.md, ta datoteka je van dosega ovog agenta).
//
// T806: "throttle:public" (60/min po IP) + "cache.control" — odgovor sadrzi iskljucivo vec
// public_listed podatke, pa smije nositi Cache-Control: public, max-age=60 (namjeran izuzetak
// od no-store pravila, docs/agents/RECIPES.md "Recept: novi javni endpoint" tacka 3).
Route::get('/public/practices', [PracticeSearchController::class, 'index'])
    ->middleware(['throttle:public', 'cache.control:public, max-age=60']);
