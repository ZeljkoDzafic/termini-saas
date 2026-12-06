# Feature parity — TerminPlus + Buky + Termini SaaS

Analiza javnih javnih funkcionalnosti (marketing/pricing stranice) i mapiranje na Termini SaaS.

## 1. TerminPlus (terminplus.net) — šta nude

### Klijent
- Online rezervacija bez poziva/poruka.
- Izbor usluge, zaposlenog i slobodnog termina.
- Podsjetnici (manje no-show).
- Prepiska/komunikacija sa biznisom.

### Vlasnik / osoblje
- Aplikacija za vlasnika (rezervacije, prihvati/odbij, ručna rezervacija).
- Kalendar/raspored zaposlenih.
- Dinamičke usluge (trajanje/tok po potrebi klijenta).
- Lista čekanja.
- Izvještaji: promet, klijenti, usluge, zaposleni.
- Više zaposlenih.
- Pravila rezervacije.

### Platforma
- iOS/Android klijentska app.
- iOS/Android/Windows vlasnička app (u marketingu).
- Web vodič/podrška.

## 2. Buky (buky.me) — šta nude

### Booking
- Self-service forma: usluga, termin, stilista/zaposleni.
- Link/vidžet za sajt i Instagram.
- Potvrda/promjena termina.
- Ograničenje broja rezervacija po danu, pauze.
- Više lokacija.

### Operativa
- Tim raspored, bez duplih rezervacija/preklapanja.
- Automatski SMS/email podsjetnici.
- Napomene o klijentima (rođendan, navike) — privatno.
- Izvještaji (Pro plan).
- Plaćanja/depoziti (navedeno kao opcija po planu).
- Korisnički portal (Rast/Pro).
- AI asistencija setupa (navedeno).
- Podrška/onboarding.

### Planovi (signal funkcionalnosti)
- START: 1 član, 150 rezervacija/mj, SMS+email podsjetnici, link/vidžet.
- RAST: do 5 članova, 350 rezervacija/mj, plaćanja/depoziti, pregled klijenata/termina.
- PRO: neograničeno članova, 900 rezervacija/mj, više lokacija, detaljni izvještaji, personalizovana podrška.

## 3. Termini SaaS — mapa pariteta

| Funkcionalnost | TerminPlus | Buky | Termini SaaS MVP | Faza |
|---|---:|---:|---:|---:|
| Javni booking link/slug | DA | DA | DA | P0 |
| Izbor usluge + zaposlenog + termina | DA | DA | DA | P0 |
| Ručna rezervacija (admin) | DA | DA | DA | P0 |
| Kalendar zaposlenih | DA | DA | DA | P0 |
| Više zaposlenih | DA | DA | DA | P0 |
| Radno vrijeme/pauze/odsustva | DA | DA | DA | P0 |
| Pravila rezervacije | DA | DA | DA | P0 |
| Potvrda/odbij/otkaži/pomjeri/no-show | DA | DA | DA | P0 |
| SMS podsjetnici | DA | DA | DA (adapter) | P1 |
| Email podsjetnici | DA | DA | DA | P1 |
| Telegram/Viber/WhatsApp podsjetnici | ne jasno | ne | DA (diferencijator) | P1 |
| Lista čekanja | DA | djelimično | DA | P1 |
| Izvještaji promet/klijenti/usluge/zaposleni | DA | DA | DA | P1 |
| Više lokacija | moguće | DA | DA | P1 |
| Klijentske napomene/preferencije | DA | DA | DA | P1 |
| Dinamičke usluge/trajanje | DA | djelimično | DA (varijante trajanja) | P2 |
| Widget embed | moguće | DA | DA | P2 |
| Online plaćanja/depoziti | ne jasno | DA | DA (adapter) | P2 |
| Korisnički portal | DA | DA | DA | P1 |
| Mobile app klijent | DA | ne jasno | DA (Flutter) | P2 |
| Owner/admin web panel | DA | DA | DA (Filament) | P0 |
| Platform super-admin | ne | ne | DA | P1 |
| Multi-tenant SaaS | ne jasno | DA | DA | P0 |
| API-first | ne jasno | ne jasno | DA | P0 |
| GDPR/opt-in/export | ne jasno | DA | DA | P1 |

## 4. Termini SaaS diferencijatori

- **Omnichannel podsjetnici**: email + SMS + Telegram + Viber + WhatsApp kaskada.
- **API-first**: isti backend za web, widget i Flutter.
- **Spec-kit disciplina**: audit, tenant isolation, testovi, schema drift.
- **Lokalni fokus**: jezici bs/hr/sr/en, lokalni kanali (Viber/WhatsApp/Telegram), regionalni biznisi.

## 5. Scope odluke

### U MVP (obavezno)
- Onboarding organizacije/lokacije.
- Usluge, osoblje, rasporedi, time-off.
- Javni booking + anti-double-booking.
- Ručni booking i upravljanje statusima.
- Klijenti i historija.
- Email notifikacije.
- Osnovni izvještaji.

### Poslije MVP (ali definirano)
- Telegram/Viber/WhatsApp kanali (adapteri već kopirani).
- Lista čekanja.
- Depoziti/online plaćanja.
- Widget embed.
- Flutter mobile app.
- AI preporuke termina/popunjenost (samo uz audit i bez auto-potvrde mimo pravila).
