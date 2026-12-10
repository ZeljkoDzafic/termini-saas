# Brend asseti: NađiTermin

Status: 2026-12-10. Proizvod se zove **NađiTermin** (nadjitermin.com). Repo je i dalje `termini-saas`.

## Paleta

Indigo (primarna, 600 `#5b5bd6`) + koral (akcenat, 500 `#e5683f`, 600 `#b9482a`) na toploj podlozi (canvas `#f7f5f2`).
Koral je u javnom dijelu glavni CTA ("Zakaži", bijeli tekst na `#b9482a` = 5,2:1), u panelima samo akcenat. Detalji: `docs/design/DESIGN-SYSTEM.md`.

Kad se paleta mijenja, mijenjaju se TAČNO dva mjesta plus jedan CSS fajl panela:

1. `platform/resources/css/app.css` (`@theme`, javni web)
2. `platform/app/Support/Branding/BrandPalette.php` (Filament; `R, G, B` stringovi)
3. `platform/resources/css/filament/panel.css` (`--dh-accent`, `--dh-ink`, `--dh-brass`)

## Tipografija

Bricolage Grotesque (display: naslovi, sati termina, wordmark) i DM Sans (tijelo), oba self-hosted preko `@fontsource-variable/*`
(bez Google Fonts CDN-a, GDPR). Inter ostaje samo kao rezerva za ćirilicu (sr-Cyrl, mk).

## Fajlovi

| Asset | Putanja |
| --- | --- |
| Znak (dva reda slotova, koralni slot = zakazan termin) | `platform/public/icons/icon.svg`, `icon-maskable.svg`, Blade `components/brand-mark.blade.php` |
| Wordmark (SVG, tekst u stazama; svijetla i tamna podloga) | `platform/public/images/nadjitermin-wordmark.svg`, `nadjitermin-wordmark-light.svg`; u HTML-u `components/wordmark.blade.php` |
| Favicon | `platform/public/icons/favicon-32.png` |
| PWA ikone | `icon-192.png`, `icon-512.png`, `icon-maskable-512.png` (znak u sigurnoj zoni 70%), `apple-touch-icon.png` (180) |
| OG slika 1200x630 | `platform/public/images/og-nadjitermin.png` (tekst na bosanskom; po jeziku se ne mijenja) |
| Ikone djelatnosti | `platform/resources/views/components/category-icon.blade.php` (ključevi = ključevi presetova) |
| Panel brend | `app/Support/Branding/PanelBrand.php`, `PanelDesign.php`, `InitialsAvatarProvider.php` |

PNG-ovi i OG slika se renderuju iz SVG-a headless Chromeom (skripta nije u repou: otvori SVG na zadatoj veličini i snimi sa
prozirnom pozadinom; maskable i apple-touch idu na punoj indigo podlozi). Wordmark staze su izvedene iz Bricolage Grotesque
(wght 760, opsz 48, razmak -0,035em) pomoću `fontkit`; ponoviti kad se mijenja ime.

## Pravila

- Bez vanjskih fontova ili CDN-a za brend (GDPR).
- Koral samo kao akcenat i CTA u javnom dijelu; ne kao primarna boja panela.
- Ime se čita iz `APP_NAME` (default "NađiTermin"); nikad zakucano u Blade-u.
- Test: `platform/tests/Feature/Filament/PanelDesignTest.php`.
