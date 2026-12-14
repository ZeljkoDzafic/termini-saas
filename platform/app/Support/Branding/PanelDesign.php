<?php

declare(strict_types=1);

namespace App\Support\Branding;

use Filament\FontProviders\LocalFontProvider;
use Filament\Panel;
use Filament\View\PanelsRenderHook;
use Illuminate\Foundation\Vite;

/**
 * Zajednicki vizuelni sloj oba Filament panela (Practice, Platform): Termini dizajn sistem
 * (docs/design/DESIGN-SYSTEM.md, resources/css/filament/panel.css), lokalni font i lokalni avatar.
 *
 * Nista od ovoga ne salje zahtjev trecoj strani: font je self-hosted DM Sans + Bricolage Grotesque (Vite), a avatar je
 * inline SVG (InitialsAvatarProvider). Filament podrazumijevano koristi Bunny Fonts i ui-avatars.com.
 */
final class PanelDesign
{
    public const string STYLESHEET = 'resources/css/filament/panel.css';

    /** Tailwind utilities samo za nase prikaze u panelu (vidi panel-utilities.css). */
    public const string UTILITIES = 'resources/css/filament/panel-utilities.css';

    public static function apply(Panel $panel): Panel
    {
        return $panel
            // LocalFontProvider bez URL-a ne ispisuje <link>; @font-face dolazi iz panel.css.
            ->font('DM Sans Variable', provider: LocalFontProvider::class)
            ->defaultAvatarProvider(InitialsAvatarProvider::class)
            ->renderHook(
                PanelsRenderHook::STYLES_AFTER,
                static fn (): string => app(Vite::class)([self::UTILITIES, self::STYLESHEET])->toHtml(),
            )
            // Produkcija bez odobrenih pravnih tekstova: vidljivo upozorenje na vrhu sadržaja (docs/LEGAL.md).
            ->renderHook(
                PanelsRenderHook::CONTENT_START,
                static fn (): string => (app()->environment('production') && ! config('legal.reviewed'))
                    ? '<div role="alert" data-legal-admin-warning style="margin:0 0 1rem;padding:.75rem 1rem;border:2px solid #b45309;border-radius:.5rem;background:#fffbeb;color:#451a03;font-weight:600">'.e((string) __('legal.admin_warning')).'</div>'
                    : '',
            );
    }
}
