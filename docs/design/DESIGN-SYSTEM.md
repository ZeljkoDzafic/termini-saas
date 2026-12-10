# Design system: NađiTermin

Status: 2026-12-10 (grana `feature/nadjitermin-brand-design`). Pravac: živahan potrošački booking ("nađi i zakaži za minut"),
topliji i lokalniji od glatkih konkurenata. Vrijednosti potiču iz koda; provjeri ih prema stvarnim fajlovima.

## Paleta (indigo + koral na toploj podlozi)

| Uloga | Token | Ključne vrijednosti |
| --- | --- | --- |
| Primarna (indigo) | `--color-brand-50..950` | 600 `#5b5bd6` (odabrani slot, linkovi; 5,4:1 sa bijelim), 950 `#1d1d4a` (naslovi, footer) |
| Akcenat / CTA (koral) | `--color-accent-50..900` | 600 `#b9482a` je podloga "Zakaži" CTA (5,2:1 sa bijelim); 500 `#e5683f` u tamnoj temi (5,4:1 sa `#2a0f08`) |
| Podloga | `--color-canvas-50..300` | 100 `#f7f5f2`; bijele kartice leže na njoj |
| Neutralna | `--color-stone-50..950` | 500 `#6b665f` (5,2:1 na canvasu), 600 `#514d47` (8,4:1 na bijeloj) |

Izvori istine: `resources/css/app.css` (`@theme`), `app/Support/Branding/BrandPalette.php`, `resources/css/filament/panel.css`.
Koral je CTA u javnom dijelu; u panelima samo akcenat (Filament `warning`).

## Boje djelatnosti (pločice)

Jedna boja po presetu (`config/presets/*.php`); `data-cat` na `.nt-tile` postavlja `--tile-bg`/`--tile-fg` (svijetla i tamna tema u `app.css`).
Izračunati kontrasti (WCAG, tekst/pozadina): svijetla tema salon 7,0; nokti 7,8; fizioterapija 7,2; masaža i spa 6,9; tattoo 12,4;
fitness 7,8; ljubimci 7,3; instrukcije 9,1; ostalo 9,6. Tamna tema svi između 8,7 i 11,5. Sve iznad AA (4,5:1).
Odabrani slot: bijelo na `#5b5bd6` 5,4:1; u tamnoj temi `#14142e` na `#8d8de6` iznad 6:1.

## Tipografija

Self-hosted (`@fontsource-variable`, bez Google Fonts zbog GDPR-a):
- Display: **Bricolage Grotesque** (naslovi, sati termina, wordmark, cijene); `font-extrabold`, tracking -0,03em.
- Tijelo: **DM Sans**.
- Rezerva za ćirilicu (sr-Cyrl, mk), koju prva dva ne pokrivaju: Inter.
Namjerno različito od ostalih proizvoda (Moj Zubar, Vozačka, Moj Psihoterapeut ne koriste ovaj par).

## Oblik

Velike pilule (dugmad, slotovi, filteri, polja pretrage: `rounded-full`) i zaobljeni blokovi (kartice `1.75rem`, pločice `1.75rem`).
Panel: `--dh-radius-sm..xl` 14/18/24/30 px, dugmad i stavke menija su pilule.

## Glavni motiv: vremenski slot

`.nt-slot` je zaobljena pilula sa satom (display font, tabularni brojevi). Odabir (`aria-pressed="true"`) daje indigo ispunu i kratak
"pop" (`nt-pop`, 0,3 s). `prefers-reduced-motion` gasi animaciju i hover pomjeranja. Slotovi se pojavljuju u heroju, u toku
zakazivanja, na pločici u imeniku/OG slici i u kalendaru panela (termin je zaobljena pilula sa satom u display fontu).

## Komponente

| Klasa / komponenta | Namjena |
| --- | --- |
| `.nt-cta`, `.nt-cta--lg`, `.nt-cta--indigo` | Jak "Zakaži" CTA (koral) i sekundarni indigo |
| `.nt-pill` | Filteri, gradovi, sekundarne akcije |
| `.nt-tile`, `<x-category-tile>`, `<x-category-icon>` | Krupne obojene pločice djelatnosti sa vlastitim SVG ikonama; `.nt-tile-pick` je radio izbor u samoprijavi |
| `.nt-card`, `.nt-card__cover`, `.nt-cover-0..5` | Kartica biznisa: fotografija (ako postoji) ili obojen blok sa inicijalima |
| `.nt-slot` | Slot sa satom |
| `.nt-skip` | Skip-link "Preskoči na sadržaj" |
| `<x-wordmark>`, `<x-brand-mark>` | Znak (dva reda slotova, koralni = zakazan termin) i wordmark |

## Teme

Svijetla i tamna (`prefers-color-scheme`). Pločice, slotovi, kartice i CTA imaju eksplicitne tamne varijante. Panel koristi `--dh-*`
tokene (tamna: canvas `#0f0e0d`, surface `#1a1918`, accent `#8d8de6`, brass `#f5876a`).

## Pristupačnost i performanse

- Skip-link na svakoj javnoj stranici, `main#sadrzaj`; `:focus-visible` indigo/koral obrisi 2-3 px.
- Pločice i slotovi su prave `a`/`button`/`label+radio` kontrole (tastatura, ime iz teksta); ikone `aria-hidden`.
- Ciljevi dodira najmanje 44 px (slot 44, CTA 48-56).
- Slike galerije/tima `loading="lazy"`; naslovna fotografija profila `fetchpriority="high"`; fontovi po `unicode-range` podskupu.

## Poznata ograničenja

- Pločice djelatnosti na landingu vode na imenik bez filtera: biznis nema atribut djelatnosti u šemi (potrebna migracija/oznaka).
- Kalendar boji termine po statusu i boji člana tima; boja usluge ne postoji u šemi.
- Svi ekrani (portal, ostale javne stranice, paneli) nisu ručno pregledani u pregledniku; pregledane su stranice navedene u CHANGELOG-u.
