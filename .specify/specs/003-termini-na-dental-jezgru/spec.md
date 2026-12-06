# Spec 003 — Termini v2 na jezgru dental-saas

Status: prijedlog (2026-12-06). Osnova: `docs/product/ANALIZA-2026-12-06.md`.

## Cilj

Termini postaju regionalni SaaS za zakazivanje (saloni, barberi, kozmetika, masaža, fizioterapija,
treneri, privatne ordinacije, servisi) koji pokriva sve što nude TerminPlus i Buky, plus kanale
i sigurnost koje oni nemaju. Platforma se ne piše od nule: `platform/` se zamjenjuje jezgrom
dental-saas (u produkciji kao Moj Zubar), bez kliničkih modula.

## Odluke

| # | Odluka | Zašto |
| --- | --- | --- |
| D1 | Baza koda = `dental-saas/platform` (main, commit 9d3c081 ili noviji), ne postojeći termini scaffold | RLS, audit, uloge, booking sa resursima, kalendar, direktorijum, notifikacije, naplata i i18n su gotovi i testirani; termini scaffold nema ni RLS ni polise |
| D2 | Postojeći termini kod se čuva na grani `legacy/mvp-v1` | ništa se ne gubi; lista čekanja, pravila i postavke se prenose kao zadaci |
| D3 | Klinički domen se uklanja, ne skriva | manje koda, manje površine za greške; pravilo "samo sintetički podaci" i dalje važi |
| D4 | Terminologija: ordinacija → biznis, pacijent → klijent, stomatolog → član tima, stolica → resurs (stolica/kabina/prostorija) | proizvod je za sve uslužne djelatnosti |
| D5 | Identifikatori, uloge i RLS ostaju kao u dental-saas (UUID, `dentalhub.organization_id` → `termini.organization_id`) | ista sigurnosna garancija |
| D6 | Domen i brend: radni naziv "Termini" | konačan naziv i domen bira vlasnik |

## Korisničke priče (nove ili izmijenjene u odnosu na dental-saas)

### T-01 Biznis bira djelatnost pri registraciji (P0)
Vlasnik bira djelatnost (frizer, barber, kozmetika, nokti, masaža, fizioterapija, trener, klinika,
servis, ostalo); sistem predlaže početne usluge, trajanja i resurse za tu djelatnost.
Acceptance: nova organizacija ima ≥ 3 predložene usluge koje vlasnik može obrisati; djelatnost se vidi u direktorijumu.

### T-02 Način potvrde rezervacije (P0)
Po biznisu i po usluzi: automatska potvrda ili ručno prihvatanje (prihvati/odbij).
Acceptance: online rezervacija na usluzi sa ručnom potvrdom ostaje "zahtjev" dok je osoblje ne prihvati; klijent dobija obavijest o ishodu; odbijanje oslobađa slot.

### T-03 Limiti i pravila (P0)
Min. najava, max. unaprijed, rok za otkazivanje (preneseno iz termini MVP-a) + limit rezervacija po danu (po biznisu i po članu tima).
Acceptance: slot engine ne nudi slotove koji krše pravilo; API odbija rezervaciju koja ga krši, sa porukom koja kaže koje pravilo.

### T-04 Segmentirane usluge (P1)
Usluga ima faze; svaka faza ima trajanje, opcionalno drugog člana tima i oznaku "pasivna" (npr. djelovanje boje) koja ne blokira osoblje, ali blokira resurs.
Acceptance: rezervacija segmentirane usluge pravi zauzeća po fazi; dva klijenta mogu biti kod istog frizera dok je jedan u pasivnoj fazi; bez dvostrukog bookinga aktivnih faza (Ustav §5).

### T-05 Varijante i upitnik uz uslugu (P1)
Usluga ima varijante (npr. kratka/srednja/duga kosa) sa svojim trajanjem i cijenom; upitnik uz uslugu može izabrati varijantu.
Acceptance: izbor varijante mijenja trajanje i cijenu prije potvrde; slot engine računa sa trajanjem varijante.

### T-06 Vidžet i QR (P1)
Biznis dobija kod za ugradnju (iframe/script) i QR kod javnog booking linka.
Acceptance: vidžet radi na tuđem domenu (dozvoljeni origin po lokaciji, kao `widget_origins` u dental-saas); QR vodi na `/b/{slug}`.

### T-07 CRM klijenata (P1)
Oznake, rođendan, napomene osoblja, broj posjeta, ukupna potrošnja, omiljeni član tima.
Acceptance: napomene osoblja nikad nisu u javnom API-ju ni u klijentskom portalu; izvoz klijenata u CSV (vlasnik).

### T-08 Prepiska (P1)
Poruke vezane za termin, preko kanala koji je klijent odobrio (Telegram/Viber/WhatsApp/SMS/e-mail).
Acceptance: poruka bez opt-in-a ide samo e-mailom/SMS-om; svaka poruka u `notification_log`.

### T-09 Paketi i bonovi (P2)
Paket N termina (npr. 10 masaža) i poklon-bon sa kodom; rezervacija troši jedan termin iz paketa.
Acceptance: stanje paketa se ne može otići u minus; poništena rezervacija vraća termin u paket.

### T-10 Depozit na online rezervaciji (P2)
Po usluzi: depozit (iznos ili %) kroz postojeći online gateway.
Acceptance: rezervacija sa depozitom je "na čekanju plaćanja" i drži slot najviše 15 min (HoldService).

### T-11 SaaS planovi i limiti (P1)
Planovi (radni prijedlog): Solo, Tim, Pro; probni period 30 dana; limiti: broj članova tima, lokacija, SMS kredit.
Acceptance: prekoračenje limita blokira dodavanje, ne postojeće termine; platform admin mijenja plan.

### T-12 Sinhronizacija kalendara (P2)
Jednosmjerni ICS feed po članu tima (postoji) + dvosmjerna Google Calendar sinhronizacija zauzeća.
Acceptance: događaj iz Google kalendara blokira slotove (`provider_busy_intervals`).

## Pravila koja ostaju na snazi

Ustav i AGENTS.md iz dental-saas: RLS na svakoj tenant tabeli, append-only audit, bez dvostrukog
bookinga, javni booking bez nepotrebne prijave, samo sintetički podaci van produkcije, migracije
su izvor istine (`db/schema.sql` snapshot).
