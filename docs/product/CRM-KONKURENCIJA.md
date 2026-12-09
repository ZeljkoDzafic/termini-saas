# Paritet sa konkurencijom: rezervacije, CRM, prepiska, kalendar (2026-12-09)

Grana `feature/termini-booking-crm-calendar`. Pokriva ono što Fresha, Booksy, SimplyBook.me, Acuity i
Setmore imaju, a Termini nije imao. Plan: `PLAN-DO-PRODUKCIJE.md` (P3-01..P3-04, P4-04), zadaci:
`.specify/specs/003-termini-na-dental-jezgru/tasks.md`.

Ovaj dokument je preporuka za pregled, ne konačna ocjena. Prevodi na hr/sr/sl/mk su prvi nacrt i traže
pregled izvornog govornika.

## 1. Šta je urađeno

| # | Funkcija | Gdje | Status |
| --- | --- | --- | --- |
| 2 | Limit termina po danu (lokacija, usluga, pružalac) | `BookingLimitGuard`, `SlotDiscoveryService`, `PublicBookingService`; polja na formama Lokacija/Usluga/Angažman | gotovo |
| 2 | Minimalna najava i horizont po usluzi (prepisuju pravilo lokacije) | `SlotDiscoveryService::bookingWindow()` | gotovo |
| 2 | Buffer prije/poslije termina | već je postojao (`services.buffer_*_min`), pokriven testom | postojalo |
| 2 | Samostalni otkaz i pomjeranje iz linka u poruci (rok, uključeno/isključeno, najviše pomjeranja) | `PatientResponseService`, rute `/termin/.../pomjeri`, polja na Lokaciji | gotovo |
| 1 | Kratki link `/r/{code}` + QR (SVG) po lokaciji i usluzi, UTM praćenje | `Domain/BookingChannels`, `BookingLinkResource`, `appointments.utm` | gotovo |
| 3 | Oznake, bilješke (šifrovane), segmentacija, pristanak za marketing | `Domain/Crm`, kartoni klijenata, `ClientSegmentResource` | gotovo |
| 3 | Program lojalnosti (bodovi, dnevnik samo za dopisivanje) | `LoyaltyService`, `CrmSettingsPage` | gotovo (bez primjene popusta, vidi § 3) |
| 3 | Evidencija nedolazaka, upozorenje, opcioni prag za blokadu online zakazivanja | `ClientActivityRecorder`, `ClientBookingGuard` | gotovo |
| 3 | Rođendanska čestitka (uz pristanak, jednom godišnje, bonus bodovi) | `BirthdayGreetingService`, `crm:birthday-greetings` | gotovo |
| 3 | Lista čekanja sa automatskom ponudom oslobođenog termina | `WaitlistOfferService`, `/lista-cekanja/...`, `waitlist:expire-offers` | gotovo |
| 7 | Recenzije: zahtjev poslije posjete, moderacija, javni prikaz | zahtjev/moderacija/prikaz su već postojali; dodan odgovor biznisa, prijava platformi, ručni zahtjev | dopunjeno |
| 4 | Prepiska uz termin, šabloni poruka, masovna obavijest segmentu uz opt-in | `Domain/Messaging`, `/poruke/...`, resursi Prepiska/Šabloni/Masovne obavijesti | gotovo |
| 5 | ICS feed po pružaocu iza tajnog opozivog tokena | `CalendarFeedTokenService`, `/kalendar/feed/{token}.ics` | gotovo |
| 5 | Dvosmjerna Google Calendar sinhronizacija iza feature flag-a | `Domain/CalendarSync` | adapter + testovi sa fake-om; **nije pokrenuto protiv pravog Googlea** |
| 6 | Video-sastanak (Zoom/Meet/Teams/Jitsi) kao polje usluge, šalje se u potvrdi | `Domain/OnlineMeetings` | gotovo |

Apple i Outlook kalendar rade preko ICS feeda (pretplata na URL, samo čitanje). Nema CalDAV/Microsoft Graph
sinhronizacije; adapter interfejs (`ExternalCalendar`) je mjesto gdje bi se dodale.

## 2. Konfiguracija

| Varijabla | Default | Svrha |
| --- | --- | --- |
| `CALENDAR_SYNC_GOOGLE_ENABLED` | `false` | uključuje Google sinhronizaciju (uz kredencijale) |
| `GOOGLE_CALENDAR_CLIENT_ID`, `GOOGLE_CALENDAR_CLIENT_SECRET` | prazno | OAuth klijent; bez njih funkcija je isključena i bez flag-a |
| `MEETINGS_JITSI_BASE_URL` | `https://meet.jit.si` | server za automatske Jitsi sobe |
| `SCHEDULING_WAITLIST_OFFER_MINUTES` | `120` | rok ponude sa liste čekanja |

Google OAuth: Web klijent, redirect URI `APP_URL/kalendar/google/povratak`, scope
`https://www.googleapis.com/auth/calendar.events`. Osjetljivi scope traži Google verifikaciju aplikacije
prije produkcijske upotrebe. Kredencijala u repou nema.

Scheduler (`routes/console.php`): `crm:birthday-greetings` (09:00), `waitlist:expire-offers` (svakih 5 min),
`calendar:sync-pull` (svakih 10 min, ne radi ništa dok je funkcija isključena).

## 3. Hook-ovi za Billing granu (paralelni rad, ovdje nije diran Billing domen ni Subscription)

- `App\Events\LoyaltyPointsRedeemed` (organizacija, klijent, bodovi, id stavke dnevnika). CRM samo skida bodove;
  popust ili besplatnu uslugu primjenjuje onaj ko sluša događaj (paketi, bonovi, depoziti).
- Termin iz ponude sa liste čekanja ima `appointments.source = 'waitlist'` (mjesto za depozit prije potvrde).
- Limiti plana (broj pružalaca, lokacija, rezervacija po mjesecu) nisu uvedeni; `BookingLimitGuard` je
  dnevni limit biznisa, ne plan pretplate.
- Nove tenant tabele ne zavise od `subscriptions`.

## 4. Sigurnost i izolacija podataka

- Sve nove tabele imaju `organization_id` + RLS (`tenant_isolation`). Dva javna ulaza bez prijave imaju
  dodatnu SELECT-only politiku koja otkriva samo red čiji ključ posjetilac već poznaje:
  `booking_links.code_lookup` (kratki kod) i `calendar_feed_tokens.token_lookup` (hash tokena).
  Oba su dokazana testom pod DB ulogom bez `BYPASSRLS`.
- Bilješke klijenata i tekst poruka su šifrovani (`*_enc`); kroz SMS/OTT kanale ne ide tekst razgovora,
  samo obavijest sa potpisanim linkom.
- ICS token: 40 slučajnih znakova, u bazi samo SHA-256, vidljiv jednom, trenutni opoziv, feed ograničen na
  biznis koji ga je izdao. Stari potpisani URL i dalje radi (nije se mogao opozvati bez rotacije APP_KEY).
- Masovne poruke i rođendanske čestitke idu samo klijentima sa `marketing_opt_in` i samo kroz kanale koje je
  klijent odobrio (opt-in kaskada).
- Svi tenant modeli su u `TenantOwnedRowFactory` (tenant isolation suite).

## 5. Poznata ograničenja i šta nije verifikovano

- Google adapter je testiran samo sa `Http::fake` i fake-om kalendara; nikad protiv pravog Googlea (nema
  kredencijala). Prvi pravi poziv zahtijeva OAuth klijent i verifikaciju aplikacije.
- Blokada online zakazivanja radi za prijavljenog klijenta; gost (ime + telefon) nema stabilan identitet, pa
  za njega ostaje samo upozorenje osoblju u kartonu.
- Limit termina po danu se primjenjuje na javne kanale; osoblje u panelu može upisati termin preko limita
  (telefonski dogovor), kao i kod ostalih pravila online rezervacije. Pomjeranje termina unutar istog dana
  koji je pun može biti odbijeno jer sam termin ulazi u brojač.
- `waitlist_entries` i `reviews` nemaju RLS (postojeće stanje jezgra). Uvođenje traži pregled tokova koji ih
  koriste iz komandi/javnih ruta; preporuka za sljedeći korak.
- Upozorenje o nedolascima nije dodato u formu termina; vidi se u kartonu klijenta (kolona, infolist) i tabeli.
- Bodovi lojalnosti se ne pretvaraju u popust automatski (vidi § 3).
- Prevodi hr/sr/sl/mk i sr-Cyrl (transliteracija iz sr) su prvi nacrt.

## 6. Migracije

`000042` limiti i pravila samoposluge, `000043` kratki linkovi, `000044` CRM, `000045` ponude liste čekanja,
`000046` surrogate ključ za `crm_settings`, `000047` odgovor/prijava recenzija, `000048` video-sastanak,
`000049` kalendar (tokeni, veze, odsustva iz vanjskog kalendara), `000050` prepiska i masovne obavijesti.
`db/schema.sql` je ažuriran uz svaku; drift provjera (isti upiti kao CI job `database`) je pokrenuta lokalno.
