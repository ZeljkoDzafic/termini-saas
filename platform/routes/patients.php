<?php

use App\Http\Controllers\Api\PatientMeController;
use App\Http\Controllers\Api\PatientTokenController;
use App\Http\Controllers\ConsentGrantController;
use App\Http\Controllers\PatientExportController;
use App\Http\Controllers\PracticeInvitationController;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;

// T402 — contracts/openapi.yaml "/patients/{patientId}/practice-invitations/{token}/accept"
// (security: bearerAuth). Repo NEMA Sanctum ni bilo kakav API-token guard (composer.json bez
// laravel/sanctum, config/auth.php ima samo "web" sesijski guard) — "bearerAuth" u ugovoru je
// aspiracijsko, jedina stvarna autentikacija u ovom repou je sesijska (isti "web" guard koji
// koristi StaffLoginTest i App\Http\Controllers\PatientAuthController). Integracija: ovaj fajl
// treba `require __DIR__.'/patients.php';` iz routes/api.php.
//
// Zasto EncryptCookies+StartSession eksplicitno ovdje: routes/api.php mapira "api" middleware
// grupu (Illuminate\Foundation\Configuration\Middleware::getMiddlewareGroups() default), koja NE
// ukljucuje sesiju — bez nje "auth" middleware nema sta citati (Request::session() baca
// exception). Namjerno BEZ pune "web" grupe (izbjegava VerifyCsrfToken — JSON/bearer klijent ne
// nosi CSRF token) i bez throttle/SubstituteBindings iz "api" grupe (nisu potrebni ovoj jednoj
// ruti, a SubstituteBindings ovdje ne bi ni pomogao jer $patientId/$token nisu Eloquent route
// modeli — kontroler ih namjerno rucno rezolvuje, vidi PracticeInvitationController).
Route::middleware([EncryptCookies::class, StartSession::class, 'auth:sanctum,web'])
    ->post('/patients/{patientId}/practice-invitations/{token}/accept', [PracticeInvitationController::class, 'accept'])
    ->name('patients.practice-invitations.accept');

// T403, contracts/openapi.yaml "/patients/{patientId}/consents" i
// ".../consents/{consentId}/revoke". T406 — export nema poseban ugovor u openapi.yaml (provjereno:
// "export" se ne pojavljuje nigdje u tom fajlu); "/patients/{patientId}/export" je izabrana da
// prati isti obrazac kao ugovorene consent putanje.
//
// Isti middleware stek kao gornja T402 ruta i isto obrazlozenje: "api" middleware grupa nema
// sesiju, EncryptCookies+StartSession je nadopunjuju bez pune "web" grupe (bez CSRF, JSON klijent
// ga ne nosi). ConsentGrant i Guardianship su namjerno globalni odnosi, ne ordinacijski — nema
// "tenant"/"tenant.required" middleware-a, samo "auth"; vlasnistvo nad $patientId provjerava se
// u samim kontrolerima preko $request->user()->patientIdentity (isti obrazac kao
// PracticeInvitationController::accept).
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
