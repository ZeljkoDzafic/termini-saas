<?php

use App\Http\Controllers\CalendarGoogleOAuthController;
use App\Http\Controllers\Patient\AppointmentCalendarController;
use App\Http\Controllers\Patient\PatientDataDownloadController;
use App\Http\Controllers\PatientAuthController;
use App\Http\Controllers\ProviderCalendarFeedController;
use App\Http\Controllers\Public\AccountDeletionController;
use App\Http\Controllers\Public\ApiDocsController;
use App\Http\Controllers\Public\AppointmentResponseController;
use App\Http\Controllers\Public\BookingLinkRedirectController;
use App\Http\Controllers\Public\ContactController;
use App\Http\Controllers\Public\DepositPaymentController;
use App\Http\Controllers\Public\HowItWorksController;
use App\Http\Controllers\Public\LandingPageController;
use App\Http\Controllers\Public\LegalPageController;
use App\Http\Controllers\Public\LocaleController;
use App\Http\Controllers\Public\MarketingOptOutController;
use App\Http\Controllers\Public\MessageThreadController;
use App\Http\Controllers\Public\PracticeMediaController;
use App\Http\Controllers\Public\PracticeProfilePageController;
use App\Http\Controllers\Public\PricingController;
use App\Http\Controllers\Public\ReviewFormController;
use App\Http\Controllers\Public\SignupVerifyController;
use App\Http\Controllers\Public\TableReservationController;
use App\Http\Controllers\Public\WaitingRoomScreenController;
use App\Http\Controllers\Public\WaitlistOfferController;
use App\Http\Controllers\Public\WebManifestController;
use App\Http\Controllers\TokenCalendarFeedController;
use App\Livewire\Onboarding\AcceptStaffInvitation;
use App\Livewire\Onboarding\PatientSignup;
use App\Livewire\Onboarding\PracticeSignup;
use App\Livewire\Patient\PatientLogin;
use App\Livewire\Patient\PatientPortal;
use App\Livewire\Public\BookAppointment;
use App\Livewire\Public\PatientIntakeForm;
use App\Livewire\Public\PracticeDirectory;
use App\Livewire\Public\TableBooking;
use App\Models\Location;
use App\Support\Legal\LegalPages;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Javni marketing/direktorijum frontend — bez auth/tenant middleware-a, isto obrazlozenje kao
// "/public/*" JSON API (routes/api.php): mora biti dostupan anonimno, bez izuzetka.
Route::get('/', LandingPageController::class)->name('home');

// Kako radi (koraci sa ekranima, video, FAQ) i kontakt/podrska (forma samo uz adresu: CONTACT_EMAIL ili
// LEGAL_COMPANY_EMAIL; honeypot + vremenski pecat + throttle:contact). Vidi docs/HOW-IT-WORKS.md.
Route::get('/kako-radi', HowItWorksController::class)->name('how-it-works');
Route::get('/kontakt', [ContactController::class, 'show'])->name('contact');
Route::post('/kontakt', [ContactController::class, 'send'])->middleware('throttle:contact')->name('contact.send');

Route::get('/sitemap.xml', function () {
    $urls = [url('/'), url('/za-biznise'), route('pricing'), url('/biznisi'), route('public.trust'), route('public.api-docs')];
    $slugs = Location::withoutTenantScope()->where('public_listed', true)->whereNotNull('public_slug')->orderBy('public_slug')->limit(5000)->pluck('public_slug');

    // Pravne stranice su u sitemap-u tek kad su pravno pregledane (inače su noindex).
    if ((bool) config('legal.reviewed')) {
        foreach (LegalPages::keys() as $legalKey) {
            $urls[] = LegalPages::url($legalKey);
        }
    }

    foreach ($slugs as $slug) {
        $urls[] = route('public.practice-profile', ['slug' => $slug]);
    }

    $urls = array_merge($urls, [route('how-it-works'), route('contact')]);

    $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';

    foreach ($urls as $url) {
        $xml .= '<url><loc>'.e($url).'</loc></url>';
    }

    return response($xml.'</urlset>', 200, ['Content-Type' => 'application/xml']);
})->name('sitemap');

Route::view('/za-biznise', 'public.for-practices')->name('public.for-practices');
// Samostalna stranica cjenovnika (ista komponenta kao sekcija #cijene na /za-biznise; cijene iz config/pricing.php).
Route::get('/cijene', PricingController::class)->name('pricing');
Route::get('/biznisi', PracticeDirectory::class)->name('public.directory');
Route::get('/biznisi/{slug}', [PracticeProfilePageController::class, 'show'])->name('public.practice-profile');
Route::get('/biznisi/{slug}/zakazi', BookAppointment::class)->middleware('throttle:public')->name('public.book');
Route::get('/biznisi/{slug}/rezervacija-stola', TableBooking::class)->middleware('throttle:public')->name('public.table-booking');

// Legacy links (old dental naming) -> new Termin naming
Route::get('/za-ordinacije', fn () => redirect('/za-biznise', 301));
Route::get('/ordinacije', fn () => redirect('/biznisi', 301));
Route::get('/ordinacije/{slug}', fn (string $slug) => redirect('/biznisi/'.$slug, 301));
Route::get('/ordinacije/{slug}/zakazi', fn (string $slug) => redirect('/biznisi/'.$slug.'/zakazi', 301));

// Kratki link / QR kod za zakazivanje (po lokaciji i usluzi) sa UTM pracenjem; vidi BookingLinkResolver.
Route::get('/r/{code}', BookingLinkRedirectController::class)->middleware('throttle:public')->where('code', '[a-z0-9]{6,12}')->name('booking-link.go');

// Backward-compatible public booking links
Route::get('/b/{slug}', [PracticeProfilePageController::class, 'show'])->name('public.booking');
Route::get('/b/{slug}/zakazi', BookAppointment::class)->middleware('throttle:public')->name('public.booking.book');
Route::get('/b/{slug}/rezervacija-stola', TableBooking::class)->middleware('throttle:public')->name('public.booking.table');

// Legal stranice — javne, staticne, bez auth-a. Sadrzaj su NACRTI (vidljiv banner na stranici)
// dok advokat ne odobri tekstove iz docs/legal/*; tada se azuriraju ISKLJUCIVO iz tih fajlova
// (docs/legal/README.md § Proces do objave) i dodaju prevodi.
// ICS kalendarski feed po provideru — `signed` middleware umjesto sesije: kalendarski klijenti
// (Google/Apple/Outlook) ne znaju za nas login, a potpisan URL vezuje provider ID pa se ne moze
// preusmjeriti na tudji kalendar. URL generise `php artisan calendar:feed-link <provider_id>`.
// Bez auth middleware-a NAMJERNO; sadrzaj je minimizovan (bez ijednog podatka pacijenta) —
// vidi ProviderCalendarFeedController.
// ICS feed iza tajnog, opozivog tokena (izdaje se u panelu; u bazi samo hash). Preporucen nacin pretplate.
Route::get('/kalendar/feed/{token}.ics', TokenCalendarFeedController::class)
    ->where('token', '[a-z0-9]{40}')
    ->middleware('throttle:60,1')
    ->name('calendar.feed');
// Povezivanje Google kalendara (OAuth) — iza feature flag-a (config/calendar_sync.php), samo vlasnik.
Route::middleware('auth')->group(function (): void {
    Route::get('/kalendar/google/spoji/{organization}/{provider}', [CalendarGoogleOAuthController::class, 'connect'])->whereUuid(['organization', 'provider'])->name('calendar.google.connect');
    Route::get('/kalendar/google/povratak', [CalendarGoogleOAuthController::class, 'callback'])->name('calendar.google.callback');
});
Route::get('/calendar/providers/{provider}.ics', ProviderCalendarFeedController::class)
    ->middleware('signed')
    ->name('calendar.provider');

// Spec 002 PX-15: TV ekran cekaonice. Potpisan link (generise ga osoblje u panelu), bez prijave,
// samo inicijali i vrijeme. Ne indeksira se (noindex u view-u).
Route::get('/cekaonica/{location}', WaitingRoomScreenController::class)
    ->middleware('signed')
    ->name('waiting-room.screen');

// Spec 002 PX-14: potvrda/otkaz termina iz podsjetnika. Potpisane rute (organizacija + termin +
// rok = pocetak termina), bez prijave. Stranica ne prikazuje ime klijenta ni uslugu.
// Spec 002 PX-16: QR na recepciji vodi na samoprijavu. Potpis bez isteka (QR je odstampan);
// bez potpisa niko ne moze slati zahtjeve u ime biznisa.
Route::get('/prijava/{location}', PatientIntakeForm::class)
    ->middleware(['signed', 'throttle:public'])
    ->name('public.intake');

// Spec 004: javna uplata depozita (iza `payments.deposit_page_enabled`); povratna stranica ne dokazuje uplatu.
Route::get('/depozit/hvala', [DepositPaymentController::class, 'thanks'])->name('deposit.thanks');

Route::middleware('signed')->group(function (): void {
    Route::get('/depozit/{organization}/{appointment}', [DepositPaymentController::class, 'show'])->middleware('throttle:public')->name('deposit.pay');
    Route::get('/termin/{organization}/{appointment}', [AppointmentResponseController::class, 'show'])->name('appointment.respond');
    Route::post('/termin/{organization}/{appointment}/potvrda', [AppointmentResponseController::class, 'confirm'])->name('appointment.respond.confirm');
    Route::post('/termin/{organization}/{appointment}/otkaz', [AppointmentResponseController::class, 'cancel'])->name('appointment.respond.cancel');
    // Samostalno pomjeranje termina iz iste poruke (limit i rok po lokaciji, vidi PatientResponseService).
    Route::get('/termin/{organization}/{appointment}/pomjeri', [AppointmentResponseController::class, 'reschedule'])->name('appointment.reschedule');
    Route::post('/termin/{organization}/{appointment}/pomjeri', [AppointmentResponseController::class, 'rescheduleStore'])->middleware('throttle:public')->name('appointment.reschedule.store');
    // Prepiska klijent <-> biznis uz termin (tekst nikad ne ide kroz SMS/OTT, samo link).
    Route::get('/poruke/{organization}/{thread}', [MessageThreadController::class, 'show'])->name('thread.show');
    Route::post('/poruke/{organization}/{thread}', [MessageThreadController::class, 'reply'])->middleware('throttle:public')->name('thread.reply');
    // Ponuda oslobodjenog termina sa liste cekanja (rok = kraj ponude).
    // Spec 006: gost pregleda, mijenja i otkazuje rezervaciju stola (potpisan link, rok = kraj boravka).
    Route::get('/rezervacija-stola/{organization}/{appointment}', [TableReservationController::class, 'show'])->whereUuid(['organization', 'appointment'])->name('table.reservation.show');
    Route::post('/rezervacija-stola/{organization}/{appointment}/otkaz', [TableReservationController::class, 'cancel'])->middleware('throttle:public')->whereUuid(['organization', 'appointment'])->name('table.reservation.cancel');
    Route::post('/rezervacija-stola/{organization}/{appointment}/izmjena', [TableReservationController::class, 'update'])->middleware('throttle:public')->whereUuid(['organization', 'appointment'])->name('table.reservation.update');

    Route::get('/lista-cekanja/{organization}/{entry}', [WaitlistOfferController::class, 'show'])->name('waitlist.offer');
    Route::post('/lista-cekanja/{organization}/{entry}/prihvati', [WaitlistOfferController::class, 'accept'])->middleware('throttle:public')->name('waitlist.offer.accept');
    Route::post('/lista-cekanja/{organization}/{entry}/odbij', [WaitlistOfferController::class, 'decline'])->middleware('throttle:public')->name('waitlist.offer.decline');
    // Ocjena posjete iz zahvalnice (spec 002, poslije posjete).
    Route::get('/ocjena/{organization}/{appointment}', [ReviewFormController::class, 'show'])->name('review.form');
    Route::post('/ocjena/{organization}/{appointment}', [ReviewFormController::class, 'store'])->middleware('throttle:public')->name('review.store');
});

// Javne pravne stranice (ujednačene rute u svih šest proizvoda; docs/LEGAL.md). Sadržaj je NACRT dok je
// config('legal.reviewed') false (baner + noindex). Stare rute (/uslovi, /privatnost, /kolacici, /impressum)
// trajno preusmjeravaju na nove.
foreach (LegalPages::PATHS as $legalKey => $legalPath) {
    Route::get('/'.$legalPath, [LegalPageController::class, 'show'])->defaults('page', $legalKey)->name('legal.'.$legalKey);
}
Route::post('/'.LegalPages::PATHS['request'], [LegalPageController::class, 'submitRequest'])->middleware('throttle:5,10')->name('legal.request.submit');
foreach (LegalPages::LEGACY as $legacyPath => $legalKey) {
    Route::get('/'.$legacyPath, fn () => redirect(LegalPages::url($legalKey), 301));
}

// Klijentski login (sesijski "web" guard, opcioni OTP korak gated na users.mfa_required).
// Namjerno u web.php, ne api.php: sesijski Auth::attempt tok treba "web" middleware grupu
// (cookies + session + CSRF) koju api.php default nema (vidi routes/patients.php komentar).
//
// Throttle NIJE opcion: config/auth.php ima JEDAN guard nad JEDNOM `users` tabelom, pa se ovom
// rutom pogadja i lozinka osoblja/dentista. Filament login ima limit 5/min, a ova ruta bez
// throttlea bi bila drugi, neogranicen ulaz na iste kredencijale — Filamentov limit bi bio
// obesmisljen. Limiter je kljucan po email+IP (vidi AppServiceProvider), ne samo po IP-u, da
// jedan napadac sa jedne adrese ne moze zakljucati tudji nalog niti obrnuto.
// Pacijentski/klijentski portal (UI).
// Prijava je namjerno BEZ "auth" middleware-a (to je ulaz), a sam portal ga trazi.
Route::get('/klijent/prijava', PatientLogin::class)
    ->middleware('guest')
    ->name('patient.login-page');

Route::get('/klijent', PatientPortal::class)
    ->middleware('auth')
    ->name('patient.portal');

Route::get('/pacijent/prijava', fn () => redirect('/klijent/prijava', 301));
Route::get('/pacijent', fn () => redirect('/klijent', 301));

Route::get('/pacijent/moji-podaci', PatientDataDownloadController::class)
    ->middleware(['auth', 'throttle:public'])
    ->name('patient.data-download');

// Zahtjev za brisanje naloga (klijent, osoblje, vlasnik). Forma odgovara ISTO za svaku adresu; link iz poruke je
// potpisan i vremenski ogranicen, GET samo prikazuje stranicu, a brisanje se zakazuje tek POST-om (jednokratno).
Route::get('/brisanje-naloga', [AccountDeletionController::class, 'form'])->middleware('throttle:public')->name('account-deletion.form');
Route::post('/brisanje-naloga', [AccountDeletionController::class, 'request'])->middleware('throttle:account-deletion')->name('account-deletion.request');
Route::middleware(['signed', 'throttle:public'])->group(function (): void {
    Route::get('/brisanje-naloga/potvrda/{deletionRequest}', [AccountDeletionController::class, 'showConfirm'])->whereUuid('deletionRequest')->name('account-deletion.confirm');
    Route::post('/brisanje-naloga/potvrda/{deletionRequest}', [AccountDeletionController::class, 'confirm'])->whereUuid('deletionRequest')->name('account-deletion.confirm.store');
    Route::get('/brisanje-naloga/otkazi/{deletionRequest}', [AccountDeletionController::class, 'showCancel'])->whereUuid('deletionRequest')->name('account-deletion.cancel');
    Route::post('/brisanje-naloga/otkazi/{deletionRequest}', [AccountDeletionController::class, 'cancel'])->whereUuid('deletionRequest')->name('account-deletion.cancel.store');
});

// Odjava od marketinskih poruka biznisa (link u poruci). Potpis bez isteka; GET samo prikazuje, POST opoziva.
Route::middleware(['signed', 'throttle:public'])->group(function (): void {
    Route::get('/odjava-poruka/{organization}/{identity}', [MarketingOptOutController::class, 'show'])->whereUuid(['organization', 'identity'])->name('marketing.optout');
    Route::post('/odjava-poruka/{organization}/{identity}', [MarketingOptOutController::class, 'store'])->whereUuid(['organization', 'identity'])->name('marketing.optout.store');
});

// Javna API dokumentacija generisana iz openapi.yaml (nikad rucno pisana lista); sirovi ugovor je na /api-docs/openapi.yaml.
Route::get('/api-docs', [ApiDocsController::class, 'index'])->middleware('throttle:public')->name('public.api-docs');
Route::get('/api-docs/openapi.yaml', [ApiDocsController::class, 'contract'])->middleware('throttle:public')->name('public.api-docs.contract');

Route::view('/privatnost-i-sigurnost', 'public.trust')->name('public.trust');

Route::get('/slike/{media}', PracticeMediaController::class)->whereUuid('media')->name('public.media');

// Samostalna registracija: nalog nastaje tek po potvrdi emaila (SignupService). Potvrda je
// GET (stranica) + POST (akcija), da skeneri linkova u mailu ne potrose token.
Route::get('/registracija-biznisa', PracticeSignup::class)->middleware('throttle:public')->name('signup.practice');
Route::get('/registracija-ordinacije', fn () => redirect('/registracija-biznisa'));
Route::get('/klijent/registracija', PatientSignup::class)->middleware('throttle:public')->name('signup.patient');
Route::get('/pacijent/registracija', fn () => redirect('/klijent/registracija', 301));
Route::get('/registracija/potvrda/{token}', [SignupVerifyController::class, 'show'])->middleware('throttle:public')->name('signup.verify');
Route::post('/registracija/potvrda/{token}', [SignupVerifyController::class, 'store'])->middleware('throttle:public')->name('signup.complete');
Route::get('/pozivnica/{organization}/{token}', AcceptStaffInvitation::class)
    ->whereUuid('organization')
    ->middleware('throttle:public')
    ->name('staff-invitation.show');

Route::get('/klijent/termini/{appointment}.ics', AppointmentCalendarController::class)
    ->middleware('auth')
    ->name('patient.appointment.ics');

Route::post('/klijent/odjava', [PatientAuthController::class, 'logout'])
    ->middleware('auth')
    ->name('patient.logout');

Route::get('/pacijent/termini/{appointment}.ics', function (Request $r, $appointment) {
    return redirect('/klijent/termini/'.$appointment.'.ics', 301);
});
Route::post('/pacijent/odjava', function () {
    return redirect('/klijent/odjava', 307);
});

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
