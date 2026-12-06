<?php

declare(strict_types=1);

use App\Http\Controllers\Public\SlotDiscoveryController;
use Illuminate\Support\Facades\Route;

// T503 (spec.md US-09, docs/agents/RECIPES.md "Recept: novi javni endpoint"): javno,
// neautentikovano otkrivanje slobodnih termina. Namjerno bez "tenant"/"tenant.required"
// middleware-a — orchestrator ukljucuje ovaj fajl u routes/api.php (vidi AGENTS.md, ta datoteka
// je van dosega ovog agenta).
//
// T806: "throttle:public" (60/min po IP, isti limit kao /public/practices) + "cache.control:
// public, max-age=60". Kratki javni kes je ovdje prihvatljiv — za razliku od
// /public/emergency/nearby (no-store: pogresno kesiran "trenutno dezuran" status je sigurnosni
// rizik), 60s star spisak slobodnih slotova ne moze naskoditi: odgovor sadrzi iskljucivo
// agregiranu slobodu izvedenu iz javno izlistanih podataka (public_listed lokacija + public
// usluga), a svaka stvarna rezervacija se IONAKO ponovo provjerava unutar booking transakcije
// (korak 7 booking algoritma, BookingService::confirm(), Ustav §5) — stale kes u najgorem
// slucaju znaci "slot vise nije dostupan" poruku pri pokusaju rezervacije, nikad dupli booking.
Route::get('/public/slots', [SlotDiscoveryController::class, 'index'])
    ->middleware(['throttle:public', 'cache.control:public, max-age=60']);
