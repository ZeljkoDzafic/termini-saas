<?php

declare(strict_types=1);

namespace App\Support\Branding;

use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\HtmlString;

/**
 * Zaglavlje brenda za Filament panele — jedno mjesto za oba (`/practice` i `/platform`).
 *
 * Tri stvari koje ovdje NISU proizvoljne:
 *
 * 1. Vraca se `Htmlable`, ne string. Filament string tretira kao URL slike i umota ga u
 *    `<img src="...">`, pa se umjesto znaka vidio samo alt tekst ("NađiTermin — biznis logo").
 *    Za `Htmlable` isti sablon ispisuje sadrzaj kao inline HTML.
 *
 * 2. Boja i velicina idu kroz `style`, ne kroz Tailwind klase. Panel ucitava ISKLJUCIVO Filamentov
 *    unaprijed kompajliran `public/css/filament/filament/app.css`; nase `resources/css/app.css`
 *    utility klase tamo ne postoje, pa su `class="h-7 w-7 text-primary-600"` bile mrtvo slovo —
 *    znak je nasljedjivao `color: var(--gray-950)` sa `.fi-logo` omotaca i bio crn i sicusan.
 *    `var(--primary-600)` je varijabla koju Filament sam ispisuje iz `->colors()`, pa znak prati
 *    paletu panela umjesto da je duplira.
 *
 * 3. Uz znak ide i ime. Kad je `brandLogo` postavljen, Filament PRESTAJE da ispisuje `brandName` u
 *    zaglavlju — pa je panel imao samo zub bez ijedne rijeci, a ime brenda je zivjelo jos samo u
 *    naslovu kartice browsera. Ovdje se ispisuju oba, pa je zaglavlje panela isti potpis kao
 *    zaglavlje javnog weba.
 *
 * Sufiks ("— ordinacija" / "— platforma") NE ide ovdje: `.fi-logo` je jednoredni flex visine
 * LOGO_HEIGHT, a u sirini bocnog menija (16rem) bi se prelomio. Sufiks ostaje u `brandName()`,
 * odakle ga Filament uzima za `<title>`, i u PWA manifestu — tamo i sluzi da se dva panela
 * razlikuju.
 */
final class PanelBrand
{
    /**
     * Visina omotaca (`.fi-logo`) koja ide uz ovaj znak — `Panel::brandLogoHeight()`.
     * Filament default je 1.5rem; zub je uzi od tipografskog logotipa pa podnosi malo vise.
     */
    public const string LOGO_HEIGHT = '2rem';

    public static function logo(): Htmlable
    {
        return new HtmlString(Blade::render(
            <<<'BLADE'
            <x-brand-mark class="" style="height: 100%; width: auto; flex: none; color: var(--primary-600)" />
            <span style="align-self: center; margin-inline-start: 0.5rem; font-family: var(--dh-font-display, inherit); letter-spacing: -0.035em; font-weight: 750; font-size: 1.25rem; white-space: nowrap">{{ $name }}</span>
            BLADE,
            ['name' => Config::string('app.name')],
        ));
    }
}
