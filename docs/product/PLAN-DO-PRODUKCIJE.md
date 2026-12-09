# Plan do produkcije — Termini (provjera 2026-12-09)

Zaključak: jezgro je zrelo (RLS, audit, kalendar sa resursima, direktorijum, naplata, podsjetnici
na 4 kanala, 7 jezika, 819 testova, PHPStan čist). Za **testiranje** fale tri stvari: ostaci
stomatološkog teksta, demo podaci za uslužne djelatnosti i server. Za **light produkciju** još
e-mail/SMS, registracija biznisa sa probnim periodom i planovi. Da bude **bolje od TerminPlus-a
i Buky-ja** treba 8 funkcija iz tabele u § 3, od kojih su 4 male.

Zadaci sa oznakama (P1-01, …) su u `.specify/specs/003-termini-na-dental-jezgru/tasks.md`.

## 1. Stanje sistema

| Oblast | Stanje | Šta fali |
| --- | --- | --- |
| Kod i kvalitet | `main`: 819 testova (lokalno 1 pad samo zbog PHP 8.6), PHPStan max 0 grešaka, šema bez drifta | CI na GitHubu nije provjeren nakon prenosa |
| Sigurnost | RLS fail-closed, append-only audit, MFA po korisniku, šifrovani lični podaci, ClamAV | `deploy:check` na serveru |
| Panel biznisa | kalendar (dan/sedmica/mjesec), Moj dan, čekaonica, termini, klijenti, usluge, cjenovnik, računi i rate, inventar, tim, odsustva, zatvaranja, pozivi na kontrolu, obavještenja klijentima, izvještaji, javni profil, istorija izmjena | CRM oznake, limit po danu, paketi |
| Javni dio | početna, direktorijum `/biznisi`, profil, online zakazivanje (direktno ili zahtjev), vidžet, ICS, ocjena posjete, samoprijava, portal klijenta | QR kod za link, depozit |
| Notifikacije | Telegram → Viber → WhatsApp → SMS kaskada + e-mail, opt-in, delivery receipts | SMTP i SMS nalog (nema kredencijala) |
| Pravila rezervacije | minimalna najava, najviše dana unaprijed, rok otkazivanja, ručna ili automatska potvrda po usluzi | limit rezervacija po danu |
| Rebrand | rute `/biznisi`, `/klijent`, `/za-biznise`; panel preveden | u prevodima još ~90 stomatoloških riječi (zub 48, dental 20, ordinacija 13, pacijent 9); 4 view-a; stare rute `/ordinacije`, `/pacijent` ostaju kao preusmjerenja |
| SaaS | registracija biznisa, `subscriptions` (plan, broj mjesta) | planovi, limiti, probni period, naplata pretplate |
| Mobilna app | `mobile/lib` je prazan; panel je PWA | Flutter klijent (faza 3) |
| Server | `docker-compose.prod.yml` (app, worker, scheduler, migrate, termini-clamav) | Coolify projekat, baza, domen, backup, GlitchTip, Kuma |

## 2. Konkurencija (izvori: terminplus.net, terminplus.net/cijene.html, buky.me, buky.me/pricing; otvoreno 2026-12-06)

| | TerminPlus | Buky |
| --- | --- | --- |
| Cijena | 20 KM/mj ili 200 KM/god, sve uključeno | 49 / 89 / 159 KM/mj (1 / 5 / neograničeno osoba; 150 / 350 / 900 rezervacija) |
| Probni period | 2 mjeseca besplatno | 14 dana |
| Kanal klijenta | vlastita app (iOS/Android) | link/vidžet, nema app |
| Podsjetnici | „automatski“, kanal nije naveden | SMS i e-mail |
| Posebno | segmentirane usluge, upitnik mijenja trajanje i cijenu, lista čekanja, prepiska, recenzije, materijal | limit po danu, profili klijenata, depoziti (najavljeno), paketi sesija, sync kalendara, AI pomoć pri podešavanju |

## 3. Matrica: gdje smo i šta radimo

| Funkcija | TerminPlus | Buky | Termini danas | Zadatak |
| --- | --- | --- | --- | --- |
| Online zakazivanje bez poziva | da | da | da | — |
| Kalendar po osoblju | da | da | da + resursi (stolica, kabina) | — |
| Ručna ili automatska potvrda | da | da | da, po usluzi | — |
| Pravila (najava, unaprijed, otkaz) | da | da | da | — |
| Limit rezervacija po danu | ne | da | ne | P3-03 |
| Lista čekanja | da | ne | da | — |
| Podsjetnici | da | SMS, e-mail | **Telegram, Viber, WhatsApp, SMS, e-mail** | P2-01 (nalozi) |
| Javni direktorijum + pretraga | samo u app-u | ne | **da, na webu, 7 jezika** | — |
| Vidžet za sajt | ne | da | da | — |
| QR kod za link | ne | da | ne | P3-01 |
| Profil klijenta (CRM) | oznake, lojalnost | rođendan, navike | karton, istorija, dug | P3-02 |
| Prepiska uz termin | da | ne | ne | P3-04 |
| Naplata, računi, rate | ne | depozit najavljen | **računi, rate, online plaćanje** | — |
| Depozit na online rezervaciji | ne | najavljen | ne | P4-02 |
| Paketi i poklon-bonovi | ne | paketi | ne | P4-03 |
| Segmentirane usluge | da | ne | ne | P4-01 |
| Recenzije | da | ne | da, poslije posjete | — |
| Izvještaji + izvoz za knjigovođu | da | Pro | da | — |
| Inventar/materijal | da | ne | da | — |
| Više lokacija | da | Pro | da | — |
| Sync Google kalendara | ne | da | ICS feed | P4-04 |
| Mobilna app za klijente | da | ne | PWA | P4-05 |
| Sigurnost (RLS, audit, MFA) | nije navedeno | nije navedeno | **da** | — |
| Jezici | bs/hr/sr | bs/sr | **bs, hr, sr, sr-Cyrl, mk, sl, en** | — |

Prednosti koje već imamo i koje treba istaći na sajtu: podsjetnici na Viber/Telegram, javni
direktorijum, naplata sa ratama, resursi u kalendaru, 7 jezika, sigurnost.

## 4. Koraci

### Faza 1 — spremno za testiranje (cilj: jedna sedmica)
1. **P1-01** Ukloniti stomatološki tekst iz prevoda i view-ova (lista iz `grep -i "zub\|dental\|ordinacij\|pacijent\|stomatolog" lang resources/views`). Gotovo kad grep vraća samo preusmjerenja i komentare.
2. **P1-02** Demo seeder: 3 biznisa (frizerski salon, kozmetički studio, fizioterapija) sa uslugama, osobljem, klijentima, terminima, računima, recenzijama. Gotovo kad svaka stranica panela ima podatke.
3. **P1-03** Coolify projekat `termini`: app, worker, scheduler, migrate, clamav; baza `termini` na DB serveru (rola bez superuser/bypassrls); noćni backup; GlitchTip projekat; Uptime Kuma monitor. Privremena adresa `termini.178-104-146-254.sslip.io` dok nema domena.
4. **P1-04** `php artisan deploy:check` zelen na serveru (APP_DEBUG=false, RLS, audit particije).
5. **P1-05** Smoke test kroz preglednik: registracija biznisa, podešavanje, javno zakazivanje, potvrda, podsjetnik u logu, račun, izvještaj — snimci ekrana kao dokaz.

### Faza 2 — light produkcija
1. **P2-01** E-mail (Brevo ili SMTP) i SMS (Infobip); Telegram i Viber bot za Termini.
2. **P2-02** Domen i HTTPS; pravni tekstovi (impressum, privatnost, uslovi) sa podacima Technetis s.p.
3. **P2-03** Planovi i probni period: 30 dana besplatno, zatim plan; limit osoblja i lokacija po planu; platformski admin mijenja plan. Radni prijedlog cijena (odluka vlasnika): Solo 25 KM, Tim 49 KM (do 5 osoba), Pro 89 KM (neograničeno, više lokacija); godišnje = 10 mjeseci.
4. **P2-04** Onboarding: izbor djelatnosti pri registraciji predlaže usluge i trajanja (T-01).
5. **P2-05** Marketing stranica `/za-biznise` sa tabelom iz § 3 i cijenama.

### Faza 3 — bolje od konkurencije (male funkcije)
1. **P3-01** QR kod i kratki link za booking stranicu (štampa za izlog/recepciju).
2. **P3-02** CRM: oznake klijenta, rođendan (sa opt-in čestitkom), broj posjeta, potrošnja, omiljeni član tima.
3. **P3-03** Limit rezervacija po danu (biznis i član tima).
4. **P3-04** Prepiska uz termin preko kanala koje je klijent odobrio.

### Faza 4 — diferencijatori
1. **P4-01** Segmentirane usluge (faze, pasivne faze ne blokiraju osoblje) — booking transakcija, jak model.
2. **P4-02** Depozit na online rezervaciji (postojeći gateway + HoldService).
3. **P4-03** Paketi termina i poklon-bonovi.
4. **P4-04** Google Calendar sync zauzeća.
5. **P4-05** Mobilna app (Flutter) za klijente i vlasnika nad postojećim API-jem.

## 5. Odluke vlasnika proizvoda

| Odluka | Zašto blokira |
| --- | --- |
| Domen i konačno ime | P2-02, linkovi u porukama |
| E-mail i SMS nalog | P2-01; bez toga nema reseta lozinke ni podsjetnika |
| Cijene i probni period | P2-03, P2-05 |
| Ciljna djelatnost za prvih 10 korisnika | redoslijed P3/P4 i demo podaci |
