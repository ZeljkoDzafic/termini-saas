# Brend asseti — Termini

Status: 2026-12-10 (poslije PR #4). Raniji dokument nije postojao u ovom repou; `BrandPalette.php` ga
referencira, pa je ovo njegov sadržaj.

## Paleta

Indigo (primarna, 600 `#5b5bd6`) + koral (akcenat, 500 `#e5683f`, 600 `#b9482a`) + topli neutrali
(canvas `#f7f5f2`, stone). Detalji i kontrasti: `docs/design/DESIGN-SYSTEM.md`.

Kad se paleta mijenja, mijenjaju se TAČNO dva mjesta plus jedan CSS fajl panela:

1. `platform/resources/css/app.css` (`@theme`, javni web)
2. `platform/app/Support/Branding/BrandPalette.php` (Filament; `R, G, B` stringovi)
3. `platform/resources/css/filament/panel.css` (`--dh-accent`, `--dh-ink`, `--dh-brass`)

## Fajlovi

| Asset | Putanja |
| --- | --- |
| Logo znak (SVG) | `platform/public/icons/icon.svg`, Blade komponenta `components/brand-mark.blade.php` |
| Wordmark | `platform/public/images/termini-wordmark.svg` |
| Favicon | `platform/public/icons/favicon-32.png` |
| PWA ikone | `platform/public/icons/icon-192.png`, `icon-512.png`, `apple-touch-icon.png` |
| Panel brend | `platform/app/Support/Branding/PanelBrand.php`, `PanelDesign.php`, `InitialsAvatarProvider.php` |

## Pravila

- Bez vanjskih fontova ili CDN-a za brend (GDPR).
- Koral samo kao akcenat; ne kao primarna boja panela.
- Test: `platform/tests/Feature/Filament/PanelDesignTest.php`.
- Konačan naziv i domen bira vlasnik (spec 003 D6); do tada radni naziv "Termini".
