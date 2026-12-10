# Design system — Termini

Status: 2026-12-10, poslije PR #4 (`feature/termini-design-locale`). Raniji `docs/design/DESIGN-SYSTEM.md` nije postojao u
ovom repou (referencira ga `panel.css`), pa vrijednosti ispod potiču iz koda; provjeri ih prema stvarnim fajlovima.

## Paleta (indigo + koral)

Termini ima vlastitu boju; nije više ink-navy + mesing kao sestrinski proizvodi.

| Uloga | Token | Ključne vrijednosti |
| --- | --- | --- |
| Primarna (indigo) | `--color-brand-50..950` | 600 `#5b5bd6` (dugmad, linkovi; 5,3:1 sa bijelim tekstom), 700 `#4a4abf`, 950 `#1d1d4a` (tamne sekcije, footer) |
| Akcenat (koral) | `--color-accent-50..900` | 500 `#e5683f`, 600 `#b9482a` (5,2:1 na bijeloj, dozvoljen za sitan tekst); štedljivo: nadnaslovi, ikone, sitni naglasci |
| Podloga | `--color-canvas-50..300` | 100 `#f7f5f2` topla papirna podloga; bijele kartice leže na njoj |
| Neutralna | `--color-stone-50..950` | topla siva, 500 `#6b665f` (5,4:1), 600 `#514d47` (8,2:1) |

Izvori istine (moraju ostati identični):

1. `platform/resources/css/app.css` (`@theme`) — javni web (Tailwind klase `bg-brand-600`, `text-accent-600`).
2. `platform/app/Support/Branding/BrandPalette.php` — Filament paneli (`ink()` indigo, `brass()` koral kao
   `warning`, `slate()` neutralna `gray`), vrijednosti kao `R, G, B`.
3. `platform/resources/css/filament/panel.css` — `--dh-accent` `#5b5bd6`, `--dh-ink` `#1d1d4a`, `--dh-brass`
   `#e5683f`, plus svijetli i tamni tokeni (`--dh-canvas`, `--dh-surface`, `--dh-label*`).

Pravila: koral nikad kao Filament `primary` (velike površine postaju kič); indigo nosi dugmad i aktivne
stavke; tekst na bijeloj podlozi najmanje 500 stupanj stone (AA).

## Tipografija

Sistemski stack bez vanjskog fonta (GDPR): SF Pro na Apple uređajima, self-hostovani Inter (`@fontsource-variable/inter`)
kao rezerva. Negativan tracking na krupnim naslovima.

## Teme

Svijetla (podrazumijevana) i tamna tema; panel koristi `--dh-*` tokene (tamna: canvas `#0f0e0d`, surface `#1a1918`, accent `#8d8de6`, brass `#f5876a`).
Javna tamna tema i nove boje NISU pregledane u pregledniku (zadatak X08, spec 004).

## Komponente i površine

Ravne površine, bijele kartice na toploj podlozi, indigo CTA dugmad, loading skeleton, `x-brand-mark`
komponenta. Pokret poštuje `prefers-reduced-motion`.
