<?php

declare(strict_types=1);

use App\Domain\Identity\PatientApiTokenService;
use App\Http\Controllers\Api\Staff\StaffAppointmentActionController;
use App\Http\Controllers\Api\Staff\StaffBlockController;
use App\Http\Controllers\Api\Staff\StaffAccountDeletionController;
use App\Http\Controllers\Api\Staff\StaffDeviceController;
use App\Http\Controllers\Api\Staff\StaffEngagementController;
use App\Http\Controllers\Api\Staff\StaffPatientController;
use App\Http\Controllers\Api\Staff\StaffPhotoController;
use App\Http\Controllers\Api\Staff\StaffScheduleController;
use App\Http\Controllers\Api\Staff\StaffTokenController;
use App\Http\Middleware\ResolveApiTenant;
use Illuminate\Support\Facades\Route;

// API sloj za osoblje (ADR-0018). Ukljucuje se iz routes/api.php.
//
// TRI SLOJA ODBRANE, svaki radi drugu stvar i nijedan ne zamjenjuje ostale:
//  1. `auth:sanctum` — zahtjev nosi vazeci token;
//  2. `abilities:staff` — token je STAFF token; token pacijenta (ADR-0017, sposobnost `patient`)
//     ovdje ne prolazi ni kad pripada korisniku koji jeste osoblje. Sposobnost je jedino mjesto
//     gdje se ta granica provjerava PRIJE nego zahtjev dodje do policy sloja;
//  3. `ResolveApiTenant` — organizacija dolazi EKSPLICITNO uz zahtjev i dokazuje se aktivno
//     clanstvo (stomatolog radi u vise ordinacija, pa se ne moze uzeti iz sesije kao na webu).
//
// Sta korisnik smije U TOJ organizaciji i dalje odlucuju policy klase kroz AccessEvaluator —
// API nema vlastitu autorizacionu granu.
// Prijava aplikacije osoblja: neautentikovana (to je ulaz), ali sa ISTIM limiterom kao web
// prijava, jer gadja istu `users` tabelu.
Route::middleware('throttle:patient-login')->group(function (): void {
    Route::post('/staff/token', [StaffTokenController::class, 'store'])->name('staff.token.store');
    Route::post('/staff/token/verify', [StaffTokenController::class, 'verify'])->name('staff.token.verify');
});

Route::middleware(['auth:sanctum', 'abilities:'.PatientApiTokenService::ABILITY_STAFF])
    ->delete('/staff/token', [StaffTokenController::class, 'destroy'])
    ->name('staff.token.destroy');

Route::middleware(['auth:sanctum', 'abilities:'.PatientApiTokenService::ABILITY_STAFF])
    ->prefix('staff')
    ->name('staff.')
    ->group(function (): void {
        // Bez ResolveApiTenant: klijent ovo zove PRVI, prije nego zna koje organizacije postoje
        // za njega. Kontroler sam filtrira po aktivnim clanstvima.
        Route::get('/engagements', StaffEngagementController::class)->name('engagements');
        // Push token uredjaja: vezan za korisnika (ne za organizaciju); iza `mobile.push_enabled`.
        Route::post('/devices', [StaffDeviceController::class, 'store'])->middleware('throttle:30,1')->name('devices.store');
        Route::delete('/devices', [StaffDeviceController::class, 'destroy'])->name('devices.destroy');
        // Brisanje naloga iz aplikacije (Play): zakazuje uz grace period, isti tok kao portal/panel.
        Route::get('/account/deletion', [StaffAccountDeletionController::class, 'show'])->name('account.deletion.show');
        Route::post('/account/deletion', [StaffAccountDeletionController::class, 'store'])->middleware('throttle:5,1')->name('account.deletion.store');
        Route::delete('/account/deletion', [StaffAccountDeletionController::class, 'destroy'])->middleware('throttle:5,1')->name('account.deletion.destroy');

        Route::middleware(ResolveApiTenant::class)->group(function (): void {
            Route::get('/patients', [StaffPatientController::class, 'index'])->name('patients.index');
            Route::get('/patients/{record}', [StaffPatientController::class, 'show'])->name('patients.show');
            Route::post('/patients/{record}/photos', StaffPhotoController::class)->middleware('throttle:30,1')->name('patients.photos');
            Route::get('/locations', [StaffScheduleController::class, 'locations'])->name('locations');
            Route::get('/appointments', [StaffScheduleController::class, 'appointments'])->name('appointments');
            // Spec 004 X21: akcije iz mobilne aplikacije (iste policy i servisi kao panel).
            Route::post('/appointments/{appointment}/confirm', [StaffAppointmentActionController::class, 'confirm'])->whereUuid('appointment')->middleware('throttle:60,1')->name('appointments.confirm');
            Route::post('/appointments/{appointment}/cancel', [StaffAppointmentActionController::class, 'cancel'])->whereUuid('appointment')->middleware('throttle:60,1')->name('appointments.cancel');
            Route::get('/blocks', [StaffBlockController::class, 'index'])->name('blocks.index');
            Route::post('/blocks', [StaffBlockController::class, 'store'])->middleware('throttle:30,1')->name('blocks.store');
        });
    });
