# Tasks — Spec 004 Paritet sa konkurencijom

Status: `[ ]` todo, `[~]` u toku, `[x]` gotovo, `[!]` blokirano. Vlasnik: K = kod (agent/inženjer),
Č = čovjek (vlasnik/ops), T = treća strana. Trud u radnim danima (grubo, nevalidirano).

## P0

- [ ] X01 Z1 Riješiti GitHub Billing, pokrenuti CI nad `main`, popraviti crveno | 0,5-2 | Č, zatim K | CI zelen
- [ ] X02 Z2 Coolify, domen, TLS, managed PG/Redis, backup + probni restore, uptime, Sentry | 3-4 | Č | `/health` 200, restore uspješan, alarm u 5 min
- [ ] X03 Z3 Zahtjevi: Viber, WhatsApp, Apple/Play, Google OAuth, e-mail, Infobip | 1 + čekanje | Č + T | zahtjevi podneseni s datumom
- [ ] X04 Z4 Advokat: uslovi, privatnost, DPA, `LEGAL_REVIEWED=true` | 2-5 kal. | T | pisano odobrenje
- [!] X05 (čeka vlasnika; kod nije mijenjan) Cjenovna odluka 30/60/90 KM naspram 25/49/89 KM; poslije odluke uskladiti `config/pricing.php`, `config/plans.php`, javnu stranicu, lang (7 jezika), testove, `PLAN-DO-PRODUKCIJE.md` | 0,5 | Č, zatim K | isti iznosi svuda
- [x] X06 RLS za `waitlist_entries` i `reviews`: migracija 000053 + `db/schema.sql` + tenant-isolation test | 0,5 | K | tenant B ne čita/upisuje
- [ ] X07 Čišćenje dental ostataka u javnom dijelu (`pricing.php` komentari/ključevi, view `for-practices`, `PatientIntake` naziv u UI) | 1 | K | grep bez dental pojmova u UI/prevodima
- [ ] X08 Vizuelni pregled javnog sajta i panela u pregledniku (svijetlo/tamno, indigo + koral) | 0,5 | Č/K | snimci ekrana, kontrast AA
- [x] X09 PHPStan level max zelen (DemoSeeder tipovi) | 0,25 | K | `phpstan analyse` bez grešaka
- [x] X10 Pregled Codex komentara na PR #1-#4 (`docs/CODEX_REVIEW_2026-12.md`) | 0,25 | K | dokument s nalazima i statusom

## P1

- [ ] X11 Pilot s 10 biznisa | 10 kal. | Č | 10 aktivnih biznisa s terminima
- [ ] X12 Z5 Memo o fiskalizaciji po jurisdikciji (FBiH, RS, HR, Srbija) | 2 | Č + T | memo radi/ne radi/nepoznato
- [ ] X13 Prva fiskalna jurisdikcija iza flag-a | ~10 | K + T | račun ovjeren kod servisera u sandboxu
- [ ] X14 Provizije osoblja (model, obračun, izvještaj) | 4-5 | K | izvještaj po periodu tačan na testnim podacima
- [ ] X15 Generičke forme i saglasnosti umjesto `PatientIntake` | 4-6 | K | forma po djelatnosti, bez dental polja
- [ ] X16 Z7 Monri u produkciji s povratom depozita; dupli callback = jedna uplata | 5-7 | K + T | sandbox plaćanje i povrat
- [ ] X17 Podsjetnici bar jednim ugovorenim kanalom u produkciji (Telegram/Viber/SMS) | 2 | K + T | poruka stiže, opt-in i limiti poštovani
- [ ] X18 Pregled mk/sl prevoda izvornog govornika | 1 | Č | potpisan pregled
- [ ] X19 Automatsko trošenje paketa pri rezervaciji (otvoreno iz spec 003 T-09) | 2 | K | paket se troši pri potvrdi termina

## P2

- [ ] X20 Z6 Play Console, keystore, zatvoreno testiranje | 2 + 14 kal. | Č | AAB potpisan, testeri uključeni
- [ ] X21 Mobilna aplikacija (Flutter) ili jači PWA | 15-20 | K | prijava, rezervacija, podsjetnici na uređaju
- [ ] X22 Google Reserve i Meta Book dugme | 5-8 | K + T | dugme vodi u tok rezervacije
- [ ] X23 Naplata pretplate (recurring) | 5-7 | K + T | pretplata se obnavlja, neuspjela naplata prelazi u grace/free
- [ ] X24 Segmentirane usluge (T-04, jak model) | 6-8 | K | jedna rezervacija, više segmenata s resursima
- [ ] X25 Marketplace SEO (imenik, structured data, sitemap) | 3-5 | K | indeksirani profili
- [ ] X26 Z8 Zajednički Billing/Fiscalization paket (tek kad prva jurisdikcija ide u produkciju) | 3-5 | K | ispravke bez cherry-picka
