# Javni sajt: NađiTermin: šta ima, šta je dodano

Pregled javnog sajta proizvoda po checklisti (stanje na grani `feat/how-it-works`, 2026-12-14). "Ima" = već postojalo na `main`; "dodano" = uvedeno u ovoj grani; "link" = pripada drugom agentu, ovdje samo povezano; "nema" = ne postoji. Prevodi koje je izveo agent (sve osim izvornog `sr`) su mašinski i označeni za lekturu.

| Stavka | Stanje | Napomena |
|---|---|---|
| Početna sa jasnom vrijednošću | ima | Landing. |
| /kako-radi (koraci, screenshotovi, video, FAQ, CTA) | dodano | `/kako-radi`: 3 koraka za klijente i 3 za biznise (6 screenshotova iz `marketing/screenshots`), Wistia video, FAQ (6), CTA, `HowTo` + `FAQPage` JSON-LD. |
| /cijene | link | sekcija `za-biznise#cijene` postoji; zasebna `/cijene`: nema na main (uvodi ga drugi agent: grana `feat/pricing-page`, `route('pricing')`, `/cijene`). Link je uvjetan (`Route::has('pricing')`) ili vodi na postojeću sekciju sa cijenama, pa nema konflikta pri merge-u. |
| Mogućnosti / funkcije | ima | `/za-biznise`, `/api-docs`, `/privatnost-i-sigurnost`. |
| FAQ | ima + dodano | FAQ na `/za-biznise` i novi FAQ na `/kako-radi` (4 postojeća + 2 nova). |
| Kontakt | dodano | `/kontakt`: adresa iz `CONTACT_EMAIL` ili `LEGAL_COMPANY_EMAIL`; honeypot, vremenski pečat, `throttle:contact`, validacija. |
| Podrška / pomoć | dodano | Blok "Brzi odgovori" na `/kontakt`. |
| O nama / pravne informacije | ima | Uslovi, privatnost, kolačići, impressum, brisanje naloga, trust. Treći agent: `feat/legal-pages`. |
| Stranice 404 / 500 / 503 sa brendom | dodano | Nije postojalo. `errors/{403,404,419,429,500,503}` samostalan layout, 7 jezika, `noindex`. |
| robots.txt | ima | `public/robots.txt` (statičan). |
| sitemap.xml sa svim javnim stranicama | ima + dodano | Ruta `sitemap` (closure); dodane `how-it-works` i `contact`. Pravne stranice nisu u sitemapu (legal grana mijenja iste rute). |
| canonical | ima | Layout. |
| Open Graph / Twitter, slika 1200x630 | ima | `App\Support\Seo\OgImage` (zadana `images/og-nadjitermin.png` 1200x630) + Twitter card. |
| favicon / manifest | ima | `/manifest.webmanifest`, `icons/*`. |
| hreflang | nema (nije primjenjivo) | Jezik u sesiji; isti URL. |
| Structured data (Organization, SoftwareApplication; Offer samo uz cijenu) | dodano | Početna: Organization, WebSite, SoftwareApplication (bez Offer); profili biznisa već imaju `LocalBusinessJsonLd`; `/kako-radi`: HowTo + FAQPage. |
| Skip-link i pristupačnost | ima | Skip-link `nt-skip` i `main#sadrzaj` već postoje; nova forma ima labele i fokus. |
| Brzina (lazy slike, webp) | dodano | Lazy slike, `srcset`, webp; poster jpg 960 px. |

## Provjera

Testovi: `HowItWorksPageTest` i `ContactPageTest` (200 na svim lokalima, CSP samo uz postavljen video, nema zahtjeva prije klika, fallback lokala na video, sitemap, 404, kontakt validacija i rate limit). Pokretanje i detalji su u `docs/HOW-IT-WORKS.md`.

## Poznata ograničenja

- Prevodi (osim `sr`) i prijevod na ćirilicu (gdje postoji) nisu lektorisani.
- Vizuelno nije provjereno u pregledaču sa pokrenutom aplikacijom (ekrani su statične slike; stilovi su pisani prema tokenima repoa).
- Cijene i pravne stranice dolaze iz grana `feat/pricing-page` i `feat/legal-pages` (drugi agenti); ovdje su samo uvjetno povezane.
