# Release checklist: NađiTermin (nadjitermin.com)

Stanje: 2026-12-12. Ovo je preporuka za ljudski pregled, ne definitivan zaključak ni pravni savjet.
Vlasnik stavke: **ti** (vlasnik proizvoda, ručno), **ja-kod** (izmjena u repou), **treća strana** (advokat, provajder, prodavnica).
Stavke označene "provjeriti aktuelno pravilo" ovise o pravilima koja se mijenjaju (Play, Apple, Huawei, regulativa).
Izvori: [operations/DEPLOYMENT.md](operations/DEPLOYMENT.md), [DEPLOY-COOLIFY-nadjitermin.md](DEPLOY-COOLIFY-nadjitermin.md),
[product/OPEN-DECISIONS.md](product/OPEN-DECISIONS.md), [product/PLAN-DO-PRODUKCIJE.md](product/PLAN-DO-PRODUKCIJE.md),
`mobile/PLAY-CHECKLIST.md`, `MARKETING-PLAN-2026-12.md` (u radnom direktoriju izvan repoa).

## A. Spremno u kodu (main)

- [x] Produkcijski Dockerfile (multi-stage: Vite build, `composer install --no-dev --optimize-autoloader`, `filament:assets`, FrankenPHP), `docker-compose.prod.yml` (`migrate`, `app`, `worker` Horizon, `scheduler`, `termini-clamav`), entrypoint sa preflightom (ja-kod, urađeno)
- [x] PHP produkcijski ini (opcache, memory_limit, bez display_errors): `platform/docker/php-production.ini` (ja-kod, urađeno u chore/deploy-readiness)
- [x] `platform/.env.production.example` pokriva sve `env()` ključeve iz `config/` (ja-kod, urađeno; kanali, plaćanja, fiskalizacija, AI, push isključeni)
- [x] `GET /up` health, `deploy:check` release gate, `scripts/smoke.sh` (ja-kod, urađeno)
- [x] Tenant izolacija: RLS + FORCE RLS, rola `termini_app` iz `platform/db/bootstrap.sql` ([DEPLOYMENT.md](operations/DEPLOYMENT.md), [RLS-COVERAGE](product/RLS-COVERAGE.md))
- [x] Vremenska zona UTC + prikaz po lokaciji: [ADR T-0006](architecture/adr/T-0006-vremenska-zona-utc-prikaz-po-lokaciji.md) (portovan u main)
- [x] TOTP, MFA osoblja ([T-0002](architecture/adr/T-0002-totp-drugi-faktor-osoblja.md), [T-0005](architecture/adr/T-0005-totp-na-klijentskom-i-mobilnom-loginu.md)), API ključevi ([T-0003](architecture/adr/T-0003-api-kljucevi-po-biznisu.md))
- [x] Brisanje naloga i marketinški pristanak ([T-0004](architecture/adr/T-0004-brisanje-naloga-i-marketinski-pristanak.md)); rezervacija stolova ([T-0007](architecture/adr/T-0007-rezervacija-stolova-za-restorane.md))
- [x] Widget za zakazivanje (`/widget.js`, `data-nadjitermin`), sitemap, robots, PWA manifest, sigurnosna zaglavlja (`SecurityHeaders`)
- [x] Cijene pretplate odlučene: 25 / 49 / 89 KM, dodatna lokacija 25 KM (OD-01). Javna stranica `/cijene` (i sekcija `#cijene` na `/za-biznise`) čita `config/pricing.php`; prije objave: `SALES_CONTACT_EMAIL`, provjera PDV/fiskalne napomene [PROVJERA]. Vidi `docs/PRICING.md`.
- [x] Demo seeder za uslužne djelatnosti (P1-02, `platform/database/seeders/DemoSeeder.php`)
- [ ] Preostali stomatološki tekst (P1-01): korisnički vidljivi tekstovi su očišćeni; ostaju interni nazivi (uloga `dentist`, enum `team_role_dental_*`) i opcioni termin "pacijent" za zdravstvene presete, vidi AGENTS.md
- [x] `DeployCheck::RLS_TABLES` uskladjen s tenant tabelama (`platform/app/Console/Commands/DeployCheck.php`; `CrossTenantRlsTest` pada kad tabela sa `organization_id` nije u `RLS_TABLES` ni u `SCOPE_ONLY_TABLES`; od 000307 su sve tenant tabele u `RLS_TABLES`)
- [ ] Docker build produkcijske slike stvarno izvršen na čistom hostu (ja-kod/ti; NIJE provjereno u ovom radu)
- [ ] Non-root korisnik u slici (ja-kod; poznato ograničenje, vidi DEPLOY-COOLIFY §0.11)

## B. Prije prvog deploya

- [ ] Hetzner + Coolify spremni, swap uključen, firewall (ti)
- [ ] PostgreSQL 17 + Redis 7 resursi u istom Coolify projektu kao app (ti)
- [ ] `db/bootstrap.sql` izvršen nad tačnom bazom; `termini_app` je NOSUPERUSER NOBYPASSRLS (ti)
- [ ] Novi `APP_KEY` generisan, spremljen u sef odvojeno od backupa (ti)
- [ ] Env varijable iz `.env.production.example` unesene; `APP_TIMEZONE=UTC`, `SESSION_SECURE_COOKIE=true`, `STAFF_MFA_REQUIRED=true`, svi kanali/plaćanja/fiskalizacija/AI/push isključeni, `DEMO_SEED_ALLOW=false` (ti)
- [ ] SMTP/mail provajder + SPF/DKIM/DMARC; bez ovoga osoblje se ne može prijaviti (ti + treća strana)
- [ ] Prvi deploy: `migrate` servis uspješan, `app` healthy, `worker` i `scheduler` healthy, ClamAV healthy (ti)
- [ ] `php artisan db:seed --force` (praznici + geo šifarnik; NE demo) (ti)
- [ ] `audit:ensure-partitions` i `deploy:check` = "Release gate prosao" (ti)
- [ ] Prvi platform admin kreiran (vidi DEPLOY-COOLIFY §7.4) (ti; komanda `php artisan platform-admin:create <email>`, test `CreatePlatformAdminCommandTest`)
- [ ] Domen, Cloudflare DNS (DNS only), Let's Encrypt, zatim proxy + Full (strict), cache bypass za `/widget.js` i panele (ti)
- [ ] `scripts/smoke.sh https://nadjitermin.com` bez FAIL (ti)
- [ ] Backup baze (S3, odvojen nalog) uključen i restore drill izvršen i zapisan (ti)

## C. Odluke vlasnika

- [ ] OD-02 fiskalizacija: ostaje fail-closed (preporuka za start) ili "račun na uređaju" (ti, uz poreskog savjetnika)
- [ ] Fiskalizacija RS (OFS): zadano ISKLJUČENA (`FISCALIZATION_BA_SRP_ENABLED=false`); implementirana kao pilot, NIJE provjerena na uređaju ni u sandboxu PURS ([FISCALIZATION-RS-OFS.md](FISCALIZATION-RS-OFS.md)). Preduslovi: odgovor PURS, ugovor/test uređaj OFS (ti, treća strana)
- [ ] Fiskalizacija i avansi [PROVJERA]: depoziti, bonovi i paketi su avans (čl. 4 i 6 Zakona) i NISU u OFS toku (`FiscalAdvanceGuard`); ne uključivati mod `required` za biznise sa depozitima dok PURS ne odgovori (ti, poreski savjetnik)
- [ ] Prije uključenja: `php artisan fiscal:process` ispiše da je fiskalizacija isključena; RLS test `FiscalRlsTest` zelen; `deploy:check` prolazi
- [ ] OD-03 prva fiskalna jurisdikcija i pilot gradovi (ti)
- [ ] OD-04 domen registrovan i zaštita imena (`nadjitermin.ba/.rs/.hr` kao preusmjerenja), e-mail adrese `no-reply@`, `platform@`, `dmarc@` (ti)
- [ ] Mail provajder: SMTP, Brevo, SendGrid ili Mailgun (ti)
- [ ] Koji kanali se uključuju na startu (preporuka: nijedan osim e-pošte; svaki kanal traži DPA + DPIA unos) (ti)
- [ ] Cijene i probni period: potvrditi 25/49/89 KM i trajanje triala; naplata pretplate (`SUBSCRIPTION_BILLING_DRIVER`) ostaje isključena dok nema ugovora; do tada plan mijenja platform admin (ti)
- [ ] Naplata pretplate (`PAYMENTS_DRIVER`, zadano `manual`, [PAYMENTS.md](PAYMENTS.md)): upisati `PAYMENTS_MANUAL_BANK_ACCOUNT` i podatke primaoca (`LEGAL_COMPANY_*`), potvrditi iznose (`config/pricing.php` ili `PAYMENTS_SUBSCRIPTION_AMOUNT_*_MINOR`) i format poziva na broj sa bankom; bez toga se nalog ne izdaje (ti)
- [ ] Stripe/Monri za pretplatu: ugovor, ključevi, sandbox test potpisa i polja događaja prije uključivanja; fiskalni račun za pretplatu (slušalac `payment.confirmed`) čeka odluku poreskog savjetnika (ti, treća strana)
- [ ] Mobilna: applicationId `app.termini.business` ili `com.nadjitermin.business` PRIJE prvog uploada (ti); ime "NađiTermin Biznis" (potvrditi)
- [ ] Nalog izdavača u prodavnicama: organizacijski (firma/s.p., D-U-N-S traje do ~30 dana, provjeriti) ili lični (ti)
- [ ] Odluka o Google Calendar sinhronizaciji (OAuth verifikacija) kao funkciji pri lansiranju ili kasnije (ti)
- [ ] Nova imena kanala: SMS sender ID `NadjiTermin` (11 znakova, mora biti registrovan kod operatera) (ti)

## D. Podešavanje (konfiguracija)

- [ ] Coolify: resursi, domen na `app` (ne na worker/scheduler), env, notifikacije nezdravih kontejnera (ti)
- [ ] Cloudflare: WAF rate limiting na `/practice/login`, `/platform/login`, `/klijent/prijava`, `/staff/token`; Rocket Loader/minify isključeni (ti)
- [ ] Mail: DNS zapisi, probni e-mail, From i linkovi provjereni (ti)
- [ ] Sentry (EU projekat) `SENTRY_DSN` (ti)
- [ ] Backup: baza (dnevno+), prilozi (S3 verzionisanje ili volumen), restore drill (ti)
- [ ] Opcionalno, kasnije: Telegram (`php artisan notifications:telegram-setup`), Viber, WhatsApp, SMS Infobip + DLR webhook tajna; webhook URL-ovi na `nadjitermin.com` (ti, treća strana)
- [ ] Opcionalno, kasnije: Firebase/FCM za push (`MOBILE_PUSH_ENABLED=true`), Google OAuth redirect `https://nadjitermin.com/kalendar/google/povratak` (ti)
- [ ] Docker log retencija na hostu (`max-size`, `max-file`) (ti; PRETPOSTAVKA)

## E. Treće strane i pravno

- [x] [ja-kod] Ujednačene javne pravne stranice `/uslovi-koristenja`, `/politika-privatnosti`, `/politika-kolacica`, `/obrada-podataka` (novo: javna obavijest o obradi), `/pravne-informacije`, `/zahtjev-podataka`; zastavica `LEGAL_REVIEWED` (zadano false: baner, noindex, upozorenje u admin panelu u produkciji); stare rute 301. Vidi `docs/LEGAL.md`.
- [ ] Popuniti `LEGAL_COMPANY_*` i `LEGAL_PRIVACY_EMAIL` u produkciji; `LEGAL_REVIEWED=true` TEK poslije pisanog odobrenja advokata (ti)
- [ ] Advokat: Uslovi korištenja, Politika privatnosti, Kolačići, Obrada podataka (DPA; potpisan ugovor još ne postoji), Pravne informacije (trenutno nacrti; operater Technetis s.p. ili drugi pravni subjekat; sve oznake `[ČEKA PRAVNI PREGLED]`) (treća strana)
- [ ] DPA sa obrađivačima (hosting Hetzner, mail provajder, SMS/Viber/WhatsApp/Telegram ako se uključe, Sentry) i DPIA unos prije uključenja svakog (treća strana + ti)
- [ ] Rokovi i tekst brisanja naloga ([T-0004](architecture/adr/T-0004-brisanje-naloga-i-marketinski-pristanak.md); `ACCOUNT_DELETION_*` su operativni default, ne pravni savjet) i retention (`RETENTION_APPLY=false` dok DPO ne potvrdi) (treća strana)
- [ ] Opt-in dokazi za poruke (WhatsApp/Viber/Telegram) i marketinški pristanak (treća strana)
- [ ] Fiskalizacija: ugovor sa integratorom/poreskom upravom po jurisdikciji; srbijanska itemizacija (DPIA otvoreno pitanje) (treća strana)
- [ ] Platni provajder (Monri, Skrill) i/ili Stripe: ugovor, test okruženje, zatim produkcijski ključevi; Stripe ne posluje direktno u BiH (provjeriti aktuelno stanje) (treća strana)
- [ ] Penetracijski test prije javnog lansiranja (treća strana, preporuka)
- [ ] Stručni pregled sadržaja koji nije pravni: tekstovi preseta za djelatnosti (`PRESETS.md`), predlošci podsjetnika (BS/HR/SR/EN) (ti)

## F. Mobilna aplikacija "NađiTermin Biznis" (osoblje; `mobile/`)

Napomena: klijentska aplikacija je planirana kasnije (P4-05). Prvo web + PWA, pa pilot, pa prodavnice (redoslijed iz plana).

- [ ] Android: keystore + `android/key.properties` van repoa, Play App Signing odlučen, `versionCode` raste (ti)
- [ ] `flutter build appbundle --release --dart-define=API_BASE_URL=https://nadjitermin.com` (bez završnog `/api`; provjeriti default u `lib/` prije builda) (ti; nije izvršeno u ovom radu)
- [ ] `targetSdk` 36 (provjeriti aktuelno pravilo Play-a i manifest-merger izvještaj) (ti)
- [ ] Play Console: ako je lični nalog, zatvoreno testiranje (12 testera, 14 dana; **provjeriti aktuelno pravilo**), organizacijski nalog može biti izuzet (provjeriti) (ti, treća strana)
- [ ] Data safety (email/lozinka, podaci klijenata koje server vrati, termini; bez pusha, kamere i lokacije), content rating (IARC), target audience odrasli, kategorija Business/Productivity (ti; pravni pregled)
- [ ] Privacy policy URL: objavljena `https://nadjitermin.com/politika-privatnosti` (stara `/privatnost` preusmjerava) nakon pravne revizije (treća strana + ti)
- [ ] Brisanje naloga: u aplikaciji nema (0 referenci); naloge osoblja kreira organizacija; odluka i URL za zahtjev je `https://nadjitermin.com/brisanje-naloga` (ti; ja-kod za in-app tok ako Apple/Play zatraži)
- [ ] Testni nalog za review (podaci samo u Play Console, sintetički; MFA prema [T-0005](architecture/adr/T-0005-totp-na-klijentskom-i-mobilnom-loginu.md)) (ti)
- [ ] Huawei AppGallery: bez pusha radi bez izmjene koda; zasebna registracija i pregled (ti, kasnije)
- [ ] Apple App Store: bundle ID `app.termini.business` (ne mijenja se nakon kreiranja), Apple Developer nalog, brisanje naloga (guideline 5.1.1(v), provjeriti aktuelno pravilo) (ti, kasnije)

## G. Marketing spremnost

- [ ] `marketing/` direktorij je kostur (README, prazni `brand/`, `copy/`, `screenshots/`, `videos/` sa `manifest.md`): nema stvarnog materijala (ja-kod + ti)
- [ ] Screenshotovi iz demo okoline sa izmišljenim podacima: `ekran-<naziv>-<sirina>-<svijetlo|tamno>.png` (ti)
- [ ] Copy po `MARKETING-PLAN-2026-12.md` (stub u planu: NađiTermin Instagram 15.12, LinkedIn 16.12 itd.): ne reklamirati AI, fiskalizaciju, online naplatu pretplate, Viber/WhatsApp/SMS podsjetnike kao radnu funkciju, Google Reserve, javne cijene (ti)
- [ ] Video uputstva: skripte i titlovi u `marketing/videos/sr`; trenutno nema (ti)
- [ ] Play listing tekstovi (samo prijedlozi u `mobile/PLAY-CHECKLIST.md`), feature graphic 1024x500, ikona 512 (ti)
- [ ] Terminologija: "termin", ne "čas" (`DESIGN-DIRECTIONS-2026-12.md`) (ti)

## H. Poslije release-a

- [ ] Uptime monitor na `/up` i naslovnoj, alarm radi (probaj ugasiti `app` na minutu) (ti)
- [ ] Sentry i Horizon failed jobs pregled prvih 7 dana (ti)
- [ ] Prva sedmica: dnevno `deploy:check`, provjera da podsjetnici izlaze (scheduler) i da se mjesečna audit particija kreira (ti)
- [ ] Prvi pilot: 1-3 biznisa; onboarding (organizacija, lokacije, usluge, osoblje, raspored), `php artisan pilot:import` za uvoz klijenata (samo uz pravnu osnovu) (ti)
- [ ] Kanal za povratne informacije i incident owner (BREACH-RESPONSE.md) (ti)
- [ ] Verifikacija vremenske zone na stvarnim terminima (sat u panelu = sat u e-mailu = sat u ICS-u) (ti)
- [ ] Odluka o širenju: kanali, naplata, mobilna prodavnica (ti)
