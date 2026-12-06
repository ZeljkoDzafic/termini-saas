<?php

use App\Http\Controllers\Api\PatientMeController;
use App\Http\Controllers\Api\PatientTokenController;
use App\Http\Controllers\ConsentGrantController;
use App\Http\Controllers\PatientExportController;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;

// T403, contracts/openapi.yaml "/patients/{patientId}/consents" i
// ".../consents/{consentId}/revoke". T406 — export nema poseban ugovor u openapi.yaml (provjereno:
// "export" se ne pojavljuje nigdje u tom fajlu); "/patients/{patientId}/export" je izabrana da
// prati isti obrazac kao ugovorene consent putanje.
//
// Middleware: "api" middleware grupa nema
// sesiju, EncryptCookies+StartSession je nadopunjuju bez pune "web" grupe (bez CSRF, JSON klijent
// ga ne nosi). ConsentGrant i Guardianship su namjerno globalni odnosi, ne ordinacijski — nema
// "tenant"/"tenant.required" middleware-a, samo "auth"; vlasnistvo nad $patientId provjerava se
// u samim kontrolerima preko $request->user()->patientIdentity.
// ADR-0017: izdavanje/opoziv tokena za mobilnog klijenta. Prijava sama je NEAUTENTIKOVANA (to je
// ulaz) ali nosi ISTI `patient-login` limiter kao web prijava — gadja istu `users` tabelu, pa bi
// bez njega bila drugi, neogranicen put do kredencijala osoblja.
Route::middleware('throttle:patient-login')->group(function (): void {
    Route::post('/patient/token', [PatientTokenController::class, 'store'])
        ->name('patients.token.store');
    Route::post('/patient/token/verify', [PatientTokenController::class, 'verify'])
        ->name('patients.token.verify');
});

Route::middleware('auth:sanctum')
    ->delete('/patient/token', [PatientTokenController::class, 'destroy'])
    ->name('patients.token.destroy');

// `auth:sanctum,web` umjesto samo `auth`: ISTI endpointi sada primaju i Bearer token (mobilni
// klijent) i sesiju (web/testovi). Ovo je ono sto `openapi.yaml` odavno deklarise kao
// `bearerAuth` — mobilni klijent NE dobija zaseban endpoint (ADR-0016).
Route::middleware([EncryptCookies::class, StartSession::class, 'auth:sanctum,web'])->group(function (): void {
    Route::get('/patient/me', PatientMeController::class)
        ->name('patients.me');
    Route::post('/patients/{patientId}/consents', [ConsentGrantController::class, 'store'])
        ->name('patients.consents.store');
    Route::post('/patients/{patientId}/consents/{consentId}/revoke', [ConsentGrantController::class, 'revoke'])
        ->name('patients.consents.revoke');
    Route::get('/patients/{patientId}/export', [PatientExportController::class, 'show'])
        ->name('patients.export');
});
