<?php

use App\Http\Controllers\Patient\AppointmentCalendarController;
use App\Http\Controllers\Patient\PatientDataDownloadController;
use App\Http\Controllers\PatientAuthController;
use App\Http\Controllers\ProviderCalendarFeedController;
use App\Http\Controllers\Public\AppointmentResponseController;
use App\Http\Controllers\Public\ConsentSigningController;
use App\Http\Controllers\Public\LabOrderController;
use App\Http\Controllers\Public\LandingPageController;
use App\Http\Controllers\Public\LocaleController;
use App\Http\Controllers\Public\PitchPageController;
use App\Http\Controllers\Public\PracticeMediaController;
use App\Http\Controllers\Public\PracticeProfilePageController;
use App\Http\Controllers\Public\ReviewFormController;
use App\Http\Controllers\Public\SignupVerifyController;
use App\Http\Controllers\Public\WaitingRoomScreenController;
use App\Http\Controllers\Public\WebManifestController;
use App\Livewire\Onboarding\AcceptStaffInvitation;
use App\Livewire\Onboarding\PatientSignup;
use App\Livewire\Onboarding\PracticeSignup;
use App\Livewire\Patient\PatientLogin;
use App\Livewire\Patient\PatientPortal;
use App\Livewire\Public\BookAppointment;
use App\Livewire\Public\EmergencyNearby;
use App\Livewire\Public\PatientIntakeForm;
use App\Livewire\Public\PracticeDirectory;
use Illuminate\Support\Facades\Route;

// Javni marketing/direktorijum frontend — bez auth/tenant middleware-a, isto obrazlozenje kao
// "/public/*" JSON API (routes/api.php): mora biti dostupan anonimno, bez izuzetka.
Route::get('/', LandingPageController::class)->name('home');

Route::view('/za-ordinacije', 'public.for-practices')->name('public.for-practices');
// Skrivena marketinska stranica: link koji se salje stomatolozima; nije u meniju, nosi noindex.
Route::get('/predstavljanje', [PitchPageController::class, 'show'])->name('public.pitch');
Route::get('/predstavljanje/{jezik}', [PitchPageController::class, 'withLocale'])
    ->where('jezik', '[A-Za-z-]{2,7}')
    ->name('public.pitch.locale');
Route::get('/ordinacije', PracticeDirectory::class)->name('public.directory');
Route::get('/ordinacije/{slug}', [PracticeProfilePageController::class, 'show'])->name('public.practice-profile');
Route::get('/ordinacije/{slug}/zakazi', BookAppointment::class)->middleware('throttle:public')->name('public.book');

Route::get('/hitna-intervencija', EmergencyNearby::class)->name('public.emergency');
// Stari engleski URL ostaje kao trajno preusmjerenje (dijeljeni linkovi, Google indeks).
Route::permanentRedirect('/emergency', '/hitna-intervencija');

// Legal stranice — javne, staticne, bez auth-a. Sadrzaj su NACRTI (vidljiv banner na stranici)
// dok advokat ne odobri tekstove iz docs/legal/*; tada se azuriraju ISKLJUCIVO iz tih fajlova
// (docs/legal/README.md § Proces do objave) i dodaju prevodi.
// ICS kalendarski feed po provideru — `signed` middleware umjesto sesije: kalendarski klijenti
// (Google/Apple/Outlook) ne znaju za nas login, a potpisan URL vezuje provider ID pa se ne moze
// preusmjeriti na tudji kalendar. URL generise `php artisan calendar:feed-link <provider_id>`.
// Bez auth middleware-a NAMJERNO; sadrzaj je minimizovan (bez ijednog podatka pacijenta) —
// vidi ProviderCalendarFeedController.
Route::get('/calendar/providers/{provider}.ics', ProviderCalendarFeedController::class)
    ->middleware('signed')
    ->name('calendar.provider');

// Spec 002 PX-15: TV ekran cekaonice. Potpisan link (generise ga osoblje u panelu), bez prijave,
// samo inicijali i vrijeme. Ne indeksira se (noindex u view-u).
Route::get('/cekaonica/{location}', WaitingRoomScreenController::class)
    ->middleware('signed')
    ->name('waiting-room.screen');

// Spec 002 PX-14: potvrda/otkaz termina iz podsjetnika. Potpisane rute (organizacija + termin +
// rok = pocetak termina), bez prijave. Stranica ne prikazuje ime pacijenta ni uslugu.
// Spec 002 PX-16: QR na recepciji vodi na samoprijavu. Potpis bez isteka (QR je odstampan);
// bez potpisa niko ne moze slati zahtjeve u ime ordinacije.
Route::get('/prijava/{location}', PatientIntakeForm::class)
    ->middleware(['signed', 'throttle:public'])
    ->name('public.intake');

Route::middleware('signed')->group(function (): void {
    Route::get('/termin/{organization}/{appointment}', [AppointmentResponseController::class, 'show'])->name('appointment.respond');
    Route::post('/termin/{organization}/{appointment}/potvrda', [AppointmentResponseController::class, 'confirm'])->name('appointment.respond.confirm');
    Route::post('/termin/{organization}/{appointment}/otkaz', [AppointmentResponseController::class, 'cancel'])->name('appointment.respond.cancel');
    // Potpis saglasnosti prstom (spec 002 PX-17): tablet u ordinaciji ili link pacijentu.
    Route::get('/saglasnost/{organization}/{consent}', [ConsentSigningController::class, 'show'])->name('consent.sign');
    Route::post('/saglasnost/{organization}/{consent}', [ConsentSigningController::class, 'store'])->middleware('throttle:public')->name('consent.sign.store');
    // Nalog zubotehnickoj laboratoriji (spec 002 PX-18), bez naloga laboratorije.
    Route::get('/laboratorija/{organization}/{order}', [LabOrderController::class, 'show'])->name('lab.order');
    Route::post('/laboratorija/{organization}/{order}', [LabOrderController::class, 'update'])->middleware('throttle:public')->name('lab.order.update');
    // Ocjena posjete iz zahvalnice (spec 002, poslije posjete).
    Route::get('/ocjena/{organization}/{appointment}', [ReviewFormController::class, 'show'])->name('review.form');
    Route::post('/ocjena/{organization}/{appointment}', [ReviewFormController::class, 'store'])->middleware('throttle:public')->name('review.store');
});

Route::view('/uslovi', 'public.legal.uslovi')->name('legal.uslovi');
Route::view('/privatnost', 'public.legal.privatnost')->name('legal.privatnost');
Route::view('/kolacici', 'public.legal.kolacici')->name('legal.kolacici');
Route::view('/impressum', 'public.legal.impressum')->name('legal.impressum');

// T401 — pacijentski login (sesijski "web" guard, opcioni OTP korak gated na users.mfa_required).
// Namjerno u web.php, ne api.php: sesijski Auth::attempt tok treba "web" middleware grupu
// (cookies + session + CSRF) koju api.php default nema (vidi routes/patients.php komentar).
//
// Throttle NIJE opcion: config/auth.php ima JEDAN guard nad JEDNOM `users` tabelom, pa se ovom
// rutom pogadja i lozinka osoblja/dentista. Filament login ima limit 5/min, a ova ruta bez
// throttlea bi bila drugi, neogranicen ulaz na iste kredencijale — Filamentov limit bi bio
// obesmisljen. Limiter je kljucan po email+IP (vidi AppServiceProvider), ne samo po IP-u, da
// jedan napadac sa jedne adrese ne moze zakljucati tudji nalog niti obrnuto.
// Pacijentski portal (UI). Do sada je postojao samo JSON endpoint bez ijedne stranice, pa se
// pacijent fakticki nije mogao prijaviti. Livewire komponente koriste ISTE servise kao JSON
// kontroleri (PatientOtpService, ConsentGrantService) — ne dupliraju logiku.
//
// Prijava je namjerno BEZ "auth" middleware-a (to je ulaz), a sam portal ga trazi. `guest`
// middleware na prijavi sprjecava da vec prijavljen korisnik ponovo pokrece OTP tok.
Route::get('/pacijent/prijava', PatientLogin::class)
    ->middleware('guest')
    ->name('patient.login-page');

Route::get('/pacijent', PatientPortal::class)
    ->middleware('auth')
    ->name('patient.portal');

Route::get('/pacijent/moji-podaci', PatientDataDownloadController::class)
    ->middleware(['auth', 'throttle:public'])
    ->name('patient.data-download');

Route::view('/privatnost-i-sigurnost', 'public.trust')->name('public.trust');

Route::get('/slike/{media}', PracticeMediaController::class)->whereUuid('media')->name('public.media');

// Samostalna registracija: nalog nastaje tek po potvrdi emaila (SignupService). Potvrda je
// GET (stranica) + POST (akcija), da skeneri linkova u mailu ne potrose token.
Route::get('/registracija-ordinacije', PracticeSignup::class)->middleware('throttle:public')->name('signup.practice');
Route::get('/pacijent/registracija', PatientSignup::class)->middleware('throttle:public')->name('signup.patient');
Route::get('/registracija/potvrda/{token}', [SignupVerifyController::class, 'show'])->middleware('throttle:public')->name('signup.verify');
Route::post('/registracija/potvrda/{token}', [SignupVerifyController::class, 'store'])->middleware('throttle:public')->name('signup.complete');
Route::get('/pozivnica/{organization}/{token}', AcceptStaffInvitation::class)
    ->whereUuid('organization')
    ->middleware('throttle:public')
    ->name('staff-invitation.show');

Route::get('/pacijent/termini/{appointment}.ics', AppointmentCalendarController::class)
    ->middleware('auth')
    ->name('patient.appointment.ics');

Route::post('/pacijent/odjava', [PatientAuthController::class, 'logout'])
    ->middleware('auth')
    ->name('patient.logout');

Route::post('/patient/login', [PatientAuthController::class, 'login'])
    ->middleware('throttle:patient-login')
    ->name('patient.login');

// OTP korak ima svoj, blazi limit: 6-cifreni kod je prostor od 10^6, a bez ogranicenja se
// drugi faktor svede na kasnjenje umjesto barijere. Uz ovo, PatientOtpService broji neuspjele
// pokusaje i ponistava kod nakon 5 (fail-closed) — rate limit sam ne bi bio dovoljan jer
// napadac moze zatraziti novi kod i nastaviti.
Route::post('/patient/login/verify-otp', [PatientAuthController::class, 'verifyOtp'])
    ->middleware('throttle:patient-login')
    ->name('patient.login.verify-otp');

// PWA manifesti se generisu iz APP_NAME (vidi WebManifestController) umjesto da stoje kao
// staticki fajlovi sa zakucanim imenom. Staticki `public/*.webmanifest` su OBRISANI — dok postoje,
// web server ih servira prije nego zahtjev dodje do Laravela, pa ove rute ne bi imale efekta.
Route::get('/manifest.webmanifest', [WebManifestController::class, 'public'])->name('manifest.public');
Route::get('/practice-manifest.webmanifest', [WebManifestController::class, 'practice'])->name('manifest.practice');

// Prekidac jezika (FR-011). POST jer mijenja stanje sesije — vidi LocaleController.
Route::post('/jezik', [LocaleController::class, 'store'])->name('locale.store');
