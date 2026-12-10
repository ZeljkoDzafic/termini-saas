<?php

declare(strict_types=1);

namespace App\Providers\Filament;

use App\Filament\Practice\Resources\Invoices\Pages\CreateInvoice;
use App\Filament\Practice\Resources\Invoices\Pages\ListInvoices;
use App\Filament\Practice\Resources\Invoices\Pages\ViewInvoice;
use App\Filament\Practice\Support\FiscalNotice;
use App\Filament\Practice\Support\PracticeNavigationGroup;
use App\Filament\Shared\Pages\Profile;
use App\Http\Controllers\Practice\PracticeDocumentController;
use App\Http\Controllers\Practice\PracticeMediaPreviewController;
use App\Http\Middleware\RequireOwnerTotp;
use App\Http\Middleware\RequireTenant;
use App\Http\Middleware\ResolveTenant;
use App\Http\Middleware\SetUiLocale;
use App\Models\User;
use App\Support\Branding\BrandPalette;
use App\Support\Branding\PanelBrand;
use App\Support\Branding\PanelDesign;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Auth\MultiFactor\Email\EmailAuthentication;
use Filament\Facades\Filament;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/**
 * T005: panel za osoblje biznisa. Tenant-scoping NE koristi Filament-ov ugrađeni ->tenant()
 * mehanizam (koji bi uveo drugi, konkurentan način rezolucije tenanta preko URL slug-a) — umjesto
 * toga se oslanja na POSTOJEĆI `App\Domain\Tenancy\TenantResolver` (ruta → header → subdomena →
 * sesija), isti koji koristi i budući javni/portal HTTP sloj. `SelectActiveOrganizationOnLogin`
 * puni sesiju nakon prijave, pa je "sesija" faktički jedini put koji ovaj panel koristi dok ne
 * postoji UI za promjenu aktivne biznisa (dokumentovano ograničenje, tasks.md T005).
 */
final class PracticePanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return PanelDesign::apply($panel)
            // FAIL-CLOSED AUTORIZACIJA (interni security review, 2026-08-04). Filament po defaultu
            // radi fail-OPEN: kad policy klasa postoji ali NEMA metodu koju trazi (`viewAny`,
            // `deleteAny`, ...), `get_authorization_response()` ne pada na Gate nego vraca
            // Response::allow(). Tako je uloga bez ClinicalRead (reception/finance/auditor_dpo)
            // mogla otvoriti liste alergija/dijagnoza/lijekova i bulk-brisati klinicke zapise —
            // policy klase su postojale, samo im je falila TA metoda. Sa strictAuthorization()
            // nedostajuca metoda baca izuzetak pri razvoju, umjesto da tiho procuri u produkciju.
            ->strictAuthorization()
            ->id('practice')
            ->path('practice')
            ->login()
            // Dvostepena prijava osoblja (kod na e-mail). Obavezna kad je
            // config('auth.staff_mfa_required') ukljucen (produkcija); lokalno i u testovima iskljucena.
            ->multiFactorAuthentication(
                [
                    EmailAuthentication::make()->codeExpiryMinutes(10),
                    // TOTP (port iz dentala, T-0002): QR kod, recovery kodovi, ugradjeno ogranicenje pokusaja (5).
                    AppAuthentication::make()->recoverable()->brandName(Config::string('app.name')),
                ],
                isRequired: fn (): bool => self::mfaRequired(),
            )
            // Profil: korisnik sam ukljucuje/iskljucuje kod na e-mail (App\Filament\Shared\Pages\Profile).
            ->profile(Profile::class, isSimple: false)
            // ADR-0018 međukorak: panel je instalabilan na home screen telefona/tableta (PWA).
            // Ovo NIJE zamjena za aplikaciju za člana tima nego jeftin put do najveće stvarne
            // koristi — ikonica na ekranu i kamera kroz `<input capture>` u upload poljima.
            // Namjerno BEZ service workera: klinički podaci se ne smiju servirati iz keša, a bez
            // keširanja SW ovdje ne bi radio ništa osim što bi dodao još jedan sloj koji može
            // servirati ustajao sadržaj. Instalabilnost na Androidu radi i sa samim manifestom.
            ->renderHook(
                PanelsRenderHook::HEAD_END,
                fn (): string => '<link rel="manifest" href="'.url('/practice-manifest.webmanifest').'">'
                    .'<meta name="theme-color" content="#5b5bd6">'
                    .'<link rel="apple-touch-icon" href="'.url('/icons/apple-touch-icon.png').'">'
                    .'<meta name="apple-mobile-web-app-capable" content="yes">'
                    // Ime pod kojim se ikonica pojavi na iOS home screenu — iz APP_NAME, ne
                    // zakucano, da se poklopi sa manifestom i sa ostatkom brendinga.
                    .'<meta name="apple-mobile-web-app-title" content="'.e(Config::string('app.name').' — '.__('ui.manifest_practice_suffix')).'">',
            )
            // Fiskalizacija nije ovjerena dok adapter nije ukljucen: obavijest na stranicama naplate
            // (App\Filament\Practice\Support\FiscalNotice). Samo informacija, ne dira fiskalizaciju.
            ->renderHook(
                PanelsRenderHook::PAGE_START,
                fn (): string => FiscalNotice::render(),
                scopes: [ListInvoices::class, ViewInvoice::class, CreateInvoice::class],
            )
            // Brend paleta umjesto Filament defaulta (ranije Amber). Panel je i dalje isti
            // proizvod kao javni web, pa ne smije izgledati kao tudja aplikacija cim se osoblje
            // prijavi. Vidi App\Support\Branding\BrandPalette za jedini drugi izvor boja.
            //
            // Mesing ide na `warning`, ne na `primary`: Filament `primary` boji dugmad i aktivne
            // stavke menija, a zlato na tolikoj povrsini prelazi u kic. Kao akcenat na upozorenju
            // radi tacno ono sto radi i na javnom webu.
            ->colors([
                'primary' => BrandPalette::ink(),
                'warning' => BrandPalette::brass(),
                'gray' => BrandPalette::slate(),
            ])
            ->brandName(Config::string('app.name').' — '.__('ui.manifest_practice_suffix'))
            ->brandLogo(PanelBrand::logo(...))
            ->brandLogoHeight(PanelBrand::LOGO_HEIGHT)
            ->favicon(asset('icons/icon.svg'))
            ->discoverResources(in: app_path('Filament/Practice/Resources'), for: 'App\\Filament\\Practice\\Resources')
            ->discoverPages(in: app_path('Filament/Practice/Pages'), for: 'App\\Filament\\Practice\\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Practice/Widgets'), for: 'App\\Filament\\Practice\\Widgets')
            // Spec 002 UX-07: enum grupe, labela se racuna po requestu (prati jezik korisnika).
            ->navigationGroups(PracticeNavigationGroup::navigationGroups())
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                // Panel NE prolazi kroz `web` middleware grupu (Filament gradi sopstveni niz), pa
                // se `SetUiLocale` mora navesti i ovdje. Bez njega je panel radio na
                // `config('app.locale')` bez obzira na `users.locale` i na izbor jezika iz
                // prekidaca — osoblje koje je izabralo cirilicu dobijalo bi latinicu, a jedini
                // nacin da promijeni jezik panela bio bi da promijeni jezik cijele platforme.
                // Mora POSLIJE StartSession (cita sesiju) i moze prije Authenticate: za gosta na
                // /practice/login pada na sesiju/Accept-Language, sto je i tacno.
                SetUiLocale::class,
                ShareErrorsFromSession::class,
                ValidateCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authenticatedRoutes(function (): void {
                Route::get('/dokumenti/{document}', PracticeDocumentController::class)->name('document');
                Route::get('/mediji/{media}', PracticeMediaPreviewController::class)->name('media');
            })
            ->authMiddleware([
                Authenticate::class,
                // Redoslijed je bitan: tenant kontekst se rezolvuje TEK nakon što je Filament
                // potvrdio autentikaciju (ResolveTenant traži autentikovanog korisnika).
                ResolveTenant::class,
                RequireTenant::class,
            ])
            // Livewire `/livewire/update` zahtjevi (akcije, paginacija, filteri, lijeni widgeti):
            // Authenticate se ponavlja kao persistent middleware. ResolveTenant NAMJERNO nije
            // persistent — Livewire ih izvrsava PRIJE komponente sa praznom destinacijom, pa bi
            // ResolveTenant zatvorio transakciju i obrisao kontekst prije prvog upita. Tenant za
            // update zahtjeve postavlja ResolveTenantForLivewireUpdate na samoj update ruti.
            ->persistentMiddleware([
                Authenticate::class,
            ])
            // Vlasnik bez TOTP-a (kad config to trazi) vodi se na profil.
            ->authMiddleware([RequireOwnerTotp::class]);
    }

    /**
     * Globalno pravilo (config('auth.staff_mfa_required')), uz izuzetak po korisniku:
     * `users.mfa_required` / `users.mfa_exempt` (User::requiresLoginOtp()). Filament ovo cita i
     * pri registraciji ruta, kad nema ni panela ni korisnika: zato `web` guard (isti koji koriste
     * paneli) i samo VEC razrijesen korisnik — guard se ne pravi pri pokretanju (to bi otvorilo
     * sesiju). U zahtjevu panela Authenticate middleware razrijesi korisnika prije MFA middlewarea.
     */
    private static function mfaRequired(): bool
    {
        $auth = auth();
        $user = $auth->hasResolvedGuards() && $auth->guard('web')->hasUser() ? $auth->guard('web')->user() : null;

        return $user instanceof User
            ? $user->requiresLoginOtp()
            : (bool) config('auth.staff_mfa_required');
    }
}
