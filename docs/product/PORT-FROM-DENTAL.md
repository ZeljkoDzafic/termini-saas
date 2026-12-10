# Prenos iz dental-saas u NađiTermin (stanje 2026-12-10)

Ovo je preporuka za ljudski pregled, ne definitivan zaključak. Izvor: `dental-saas` `main` (PR #33, #34),
čitano bez izmjena. Pravne i regulatorne tvrdnje (rokovi čuvanja, osnova obrade, tekst pristanka) NISU
potvrđene i traže advokata. Prenose se obrasci i mehanizmi, ne klinički domen: dental nazivi i zdravstveni
pojmovi se ne uvode (AGENTS.md).

Legenda: **postoji** = već u termini-saasu (ne dira se); **prenosim** = ovaj branch; **n/p** = ne primjenjuje se.

| # | Dental funkcija | Status | Napomena / razlog |
|---|---|---|---|
| 1 | Dvostruka registracija listenera (`SelectActiveOrganizationOnLogin` izvršavan dvaput) | prenosim | Isti defekt postoji i ovdje (`Event::listen` + auto-discovery). Uklonjeno, test `ListenerRegistrationTest`. |
| 2a | Brisanje naloga klijenta u aplikaciji/web portalu | prenosim | Dental: trenutno brisanje samo za pacijenta. Ovdje: grace period, anonimizacija, audit. |
| 2b | Zahtjev za brisanje sa javne stranice (isti odgovor za svaku adresu, jednokratan potpisan link, izvršava tek POST) | prenosim | Novo u odnosu na dental (dental ima samo prijavljeni tok). |
| 2c | Brisanje naloga vlasnika biznisa | prenosim | Dental: nalog osoblja se odbija. Ovdje: vlasnik uz blokade (budući termini, jedini vlasnik sa aktivnom pretplatom) bez tihog otkazivanja. |
| 2d | Izvoz podataka klijenta (JSON) | postoji | `PatientExportService`, `/pacijent/moji-podaci`, `/patients/{id}/export`; dopunjen terminima i pristancima. |
| 2e | Izvoz podataka vlasnika biznisa | prenosim | Dental nema; novi `BusinessExportService` + stranica u panelu. |
| 3 | Marketinški pristanak (tabela, RLS, opoziv, audit, verzija teksta) | prenosim | Ovdje postoji samo boolean `marketing_opt_in` na zapisu klijenta (bez opoziva od klijenta, verzije, audita). Nova tabela `marketing_consents`, boolean se sinhronizuje. |
| 3b | Rođendanske poruke samo uz pristanak | postoji + pojačano | `BirthdayGreetingService` već traži opt-in; sada traži važeći red u `marketing_consents` (namjena `birthday_greeting`). |
| 3c | Recall (rebooking) poruke samo uz pristanak, odjava u poruci | prenosim | `RecallInviteService` danas šalje bez pristanka. Namjena `recall`, komanda `clients:recall-invites`. |
| 4 | TOTP drugi faktor (Filament AppAuthentication), recovery kodovi | prenosim | ADR-0020 iz dentala; zavisnost `bacon/bacon-qr-code`. E-mail OTP ostaje. |
| 4b | Politika `STAFF_OWNER_TOTP_REQUIRED` + `RequireOwnerTotp` | prenosim | Vlasnik biznisa bez TOTP-a ne ulazi u panel kad je politika uključena. |
| 4c | Dental ispravke: samostalno uključen e-mail kod/TOTP vrijedi i na klijentskoj/mobilnoj prijavi; audit promjene MFA politike | prenosim | Isti propust je postojao ovdje (`requiresLoginOtp`, `setMfaMode` bez traga). |
| 5 | API ključevi po biznisu (hash, scope, istek, rotacija, audit, rate limit) | prenosim | Novo za termini; tabela `api_keys` sa RLS; prefiks ključa `ntk` umjesto `dhk`. |
| 5b | Javna API dokumentacija iz OpenAPI + test usklađenosti ruta i ugovora | prenosim | Ovdje `contracts/openapi.yaml` postoji, ali bez testa sinhronizacije; test + stranica `/api-docs`. |
| 6 | Retention review/report + admin pregled | prenosim | Postoji samo `RetentionPolicyService`; dodaje se `documents:retention-review`, `documents:retention-report`, platform stranica. Rokovi NEPOTVRĐENI. |
| 7a | Okvir za statutorne izvještaje (ZZJZ šabloni) | n/p | Zdravstveni zavodski obrasci; za uslužne djelatnosti nema ekvivalenta u opsegu. |
| 7b | AI nacrt bilješke iz diktata (`AiGateway`, `NoteDraftService`) | n/p | Nema kliničke bilješke. Nacrt odgovora na poruku klijentu bi slao lične podatke vanjskom provajderu (pravilo 11 AGENTS.md, DPA nepotvrđen) pa se odlaže; nije za ovaj branch. |
| 7c | `RequireOwnerTotp` middleware | prenosim | Vidi 4b. |
| 7m | Prevođenje i paritet jezika za nove tekstove | prenosim | Zasebni lang fajlovi (`privacy`, `marketing`, `api_access`, `retention`, `fiscal_notice`) u 7 jezika, dodani u `ParityLocaleFilesTest`. |
| 7d | Fiscal notice u računima | prenosim | Panel ne prikazuje napomenu da integracija fiskalizacije nije ovjerena. Napomena je informativna, fail-closed ostaje. |
| 7e | Runbook za povredu podataka (`BREACH-RESPONSE.md`) | prenosim | Neutralna verzija u `docs/operations/BREACH-RESPONSE.md`; rokovi i obaveza prijave NEPOTVRĐENI (advokat). |
| 7f | `deploy:check` dopune (TOTP politika, retention, API ključevi) | prenosim | Upozorenja, ne greške. |
| 7g | Android hardening (`allowBackup=false`, R8, adaptive icon) | postoji | `mobile/android` već ima `allowBackup="false"`; ostalo se ne dira. |
| 7h | CI posao za Flutter | postoji | `.github/workflows/mobile.yml`. |
| 7i | Email/SMS/Viber kaskada kanala | postoji | `CascadeClientMessageSender`, `ChannelCascade`; marketinške poruke je koriste. |
| 7j | Rate limit i testovi izolacije prijave pacijenta/osoblja | postoji | Već pokriveno u termini testovima; ne dira se. |
| 7k | Radiološka galerija / DICOM (ADR-0022) | n/p | Zdravstveni domen. |
| 7l | Laboratorijski nalozi sa slikama (PR #33) | n/p | Zdravstveni domen. |

## Šta ostaje (stanje nakon grane close-code-tasks, 2026-12-10)

Detalji: [`docs/CLOSE-CODE-TASKS.md`](../CLOSE-CODE-TASKS.md).

- Urađeno u close-code-tasks: klijent samostalno daje/opoziva marketinški pristanak u portalu i na formi za zakazivanje; RLS provjera pod ne-privilegovanom ulogom
  za odjavu, brisanje naloga i API ključ; anonimizacija poruka i recenzija; WhatsApp poziv na ponovni termin ima odjavu preko stranice (šablon nepromijenjen).
- TOTP na klijentskom i mobilnom login putu: odgođeno (ADR `T-0005`); WebAuthn: ne.
- WhatsApp odgovor "STOP" kao odjava: traži dolazni Meta webhook (treća strana).
- Pravni tekstovi: tekst marketinskog pristanka (`birthday-v1`, `recall-v1`), grace period i granice brisanja, rokovi čuvanja, obaveza prijave povrede (advokat).
- AI nacrt odgovora na poruku klijenta: odloženo (nema DPA/provajdera; pravilo 11 AGENTS.md).
- Provjera pod stvarnom produkcijskom DB ulogom na stagingu (testovi koriste ulogu napravljenu u transakciji lokalne baze).
