<?php

use App\Http\Controllers\HealthController;
use App\Http\Controllers\PaymentCallbackController;
use App\Http\Controllers\Webhooks\InfobipDeliveryReportController;
use App\Http\Controllers\Webhooks\SubscriptionWebhookController;
use App\Http\Controllers\Webhooks\TelegramWebhookController;
use App\Http\Controllers\Webhooks\ViberWebhookController;
use App\Http\Controllers\Webhooks\WhatsAppWebhookController;
use Illuminate\Support\Facades\Route;

// TODO: Vecina API ruta dolazi iz ugovora definisanog u
// .specify/specs/001-core-platform/contracts/openapi.yaml (vidi tasks.md T101+).
// JEDINA `/up` ruta u aplikaciji — Laravelov ugradjeni `health: '/up'` je uklonjen iz
// bootstrap/app.php da dvije rute ne otimaju isti URI (vidi komentar u HealthController).
Route::get('/up', HealthController::class);

// "/public/*" — javni, neautentikovani direktorijum/hitna pomoc (T803/T805/T902/T903). Namjerno
// bez "tenant"/"tenant.required" middleware-a; svaki fajl obrazlaze zasto u sopstvenom komentaru.
require __DIR__.'/public/practices.php';
require __DIR__.'/public/practice-profile.php';
require __DIR__.'/public/slots.php';
require __DIR__.'/public/widget.php';
require __DIR__.'/public/tables.php';

// T402/T403/T406 — pacijentske, autentikovane rute (practice-invitations, consents, export).
// routes/patients.php obrazlaze zasto nose sopstveni EncryptCookies+StartSession+"auth" stek
// umjesto oslanjanja na "api" middleware grupu (koja nema sesiju).
require __DIR__.'/patients.php';

// ADR-0018 — API sloj za osoblje (mobilna aplikacija za stomatologa). Token sposobnost `staff`,
// organizacija kao eksplicitan parametar; vidi komentar u samom fajlu.
require __DIR__.'/staff.php';

// Integracioni API biznisa: autentikacija API kljucem (api.key:<dozvola>), ne Sanctum tokenom i ne sesijom.
require __DIR__.'/integration.php';

// Callback platnog provajdera — NEAUTENTIKOVAN vanjski POST. Namjerno u api.php, ne web.php:
// "web" grupa bi vanjski POST bez CSRF tokena odbila sa 419 i callback nikad ne bi stigao.
// Potpis se verifikuje PRIJE ijedne izmjene stanja (vidi PaymentCallbackController).
Route::post('/webhooks/payments/{gateway}', PaymentCallbackController::class)
    ->middleware('throttle:120,1')
    ->name('payments.callback');

// Naplata pretplate (spec 004 X23): potpisan webhook provajdera; iskljuceno (404) dok nije podesen driver.
Route::post('/webhooks/subscriptions/{provider}', SubscriptionWebhookController::class)
    ->middleware('throttle:120,1')
    ->name('webhooks.subscriptions');

// Messaging opt-in webhookovi — NEAUTENTIKOVANI vanjski POST, isti razlozi kao payments callback
// (api.php a ne web.php: CSRF bi odbio vanjski POST sa 419). Autentikacija je platformska i
// fail-closed: Telegram preko `X-Telegram-Bot-Api-Secret-Token` zaglavlja, Viber preko
// `X-Viber-Content-Signature` HMAC potpisa — bez konfigurisanog secreta/tokena endpoint vraca
// 404 (vidi kontrolere). Nijedan nije u openapi.yaml — isti presedan kao payments callback:
// oblik tijela diktira platforma, ne nas ugovor.
Route::post('/webhooks/telegram', TelegramWebhookController::class)
    ->middleware('throttle:120,1')
    ->name('webhooks.telegram');
Route::post('/webhooks/viber', ViberWebhookController::class)
    ->middleware('throttle:120,1')
    ->name('webhooks.viber');

// WhatsApp (Meta) dolazni webhook: GET verifikacija pretplate, POST potpisan (X-Hub-Signature-256); odgovor "STOP" = odjava.
Route::get('/webhooks/whatsapp', [WhatsAppWebhookController::class, 'verify'])
    ->middleware('throttle:120,1')
    ->name('webhooks.whatsapp.verify');
Route::post('/webhooks/whatsapp', [WhatsAppWebhookController::class, 'receive'])
    ->middleware('throttle:120,1')
    ->name('webhooks.whatsapp');

// Infobip delivery report (DLR) — zatvara razliku izmedju "provajder primio" i "pacijent dobio".
// Blazi throttle od ostalih webhookova: jedan poziv nosi VISE izvjestaja i Infobip ih salje u
// naletima nakon masovnog slanja podsjetnika, pa bi 120/min ovdje bio pretijesan.
Route::post('/webhooks/infobip/delivery', InfobipDeliveryReportController::class)
    ->middleware('throttle:600,1')
    ->name('webhooks.infobip.delivery');
