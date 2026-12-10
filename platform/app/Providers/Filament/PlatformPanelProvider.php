<?php

declare(strict_types=1);

namespace App\Providers\Filament;

use App\Filament\Shared\Pages\Profile;
use App\Http\Middleware\PlatformAdminRlsContext;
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
use Filament\Widgets\AccountWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Config;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/**
 * T005: panel za platform admina — organizacije, licence, moderacija. NAMJERNO bez
 * "tenant"/"tenant.required" middleware-a (za razliku od PracticePanelProvider): platform admin
 * po definiciji radi PREKO organizacija, ne unutar jedne. `User::canAccessPanel()` provjerava
 * `is_platform_admin` (migracija 0001_01_01_000014) — nema tenant kontekst da provjerava.
 */
final class PlatformPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return PanelDesign::apply($panel)
            // Vidi obrazlozenje u PracticePanelProvider: Filament je fail-open na nedostajucu
            // policy metodu, strictAuthorization() to prevrce u fail-closed.
            ->strictAuthorization()
            ->id('platform')
            ->path('platform')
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
            // Ista brend paleta kao practice panel i javni web (ranije Filament Indigo).
            //
            // PAZI: dva panela se sada NE razlikuju po boji. Razlikuju se po imenu u zaglavlju
            // ("— platforma" vs "— biznis") i po putanji. Ako neko ikad pocne da se oslanja
            // na boju da zna gdje je — a platform panel vidi PREKO svih biznis — taj signal
            // treba vratiti namjerno i eksplicitno, ne slucajnim Filament defaultom.
            ->colors([
                'primary' => BrandPalette::ink(),
                'warning' => BrandPalette::brass(),
                'gray' => BrandPalette::slate(),
            ])
            ->brandName(Config::string('app.name').' — '.__('ui.manifest_platform_suffix'))
            ->brandLogo(PanelBrand::logo(...))
            ->brandLogoHeight(PanelBrand::LOGO_HEIGHT)
            ->favicon(asset('icons/icon.svg'))
            ->discoverResources(in: app_path('Filament/Platform/Resources'), for: 'App\\Filament\\Platform\\Resources')
            ->discoverPages(in: app_path('Filament/Platform/Pages'), for: 'App\\Filament\\Platform\\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Platform/Widgets'), for: 'App\\Filament\\Platform\\Widgets')
            ->widgets([
                AccountWidget::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                // Vidi obrazlozenje u PracticePanelProvider: Filament ne prolazi kroz `web`
                // middleware grupu, pa se UI locale mora postaviti i ovdje.
                SetUiLocale::class,
                ShareErrorsFromSession::class,
                ValidateCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            // Persistent: Livewire `/livewire/update` zahtjevi ponovo provjeravaju prijavu.
            ->authMiddleware([
                Authenticate::class,
                PlatformAdminRlsContext::class,
            ], isPersistent: true);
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
