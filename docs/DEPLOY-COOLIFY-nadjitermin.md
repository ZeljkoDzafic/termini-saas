# Deploy: NađiTermin (nadjitermin.com) na Hetzner Coolify + Cloudflare

Stanje: 2026-12-12. Ovo je preporuka za ljudski pregled, ne definitivan zaključak. Proizvod NIJE deployovan ni
provjeren na živom Coolify-ju. Sve označeno kao **PRETPOSTAVKA** nije potvrđeno u repou ni na serveru
(detalji Coolify UI-ja se mijenjaju između verzija; provjeri na svojoj instanci).

Povezano: [operations/DEPLOYMENT.md](operations/DEPLOYMENT.md) (arhitektura, RLS, release gate),
[operations/PRODUCTION.md](operations/PRODUCTION.md), [RELEASE-CHECKLIST.md](RELEASE-CHECKLIST.md),
`platform/.env.production.example`, `scripts/smoke.sh`.

## 0. Rizici specifični za NađiTermin (pročitaj prvo)

1. **Vremenska zona (ADR T-0006)**: u `main`-u je port ADR-a urađen (provjereno: `config/app.php`
   `'timezone' => env('APP_TIMEZONE','UTC')`, `config/database.php` pgsql `timezone` = `DB_TIMEZONE` ili `APP_TIMEZONE`).
   Zato u produkciji MORA biti `APP_TIMEZONE=UTC` (i NE postavljati `DB_TIMEZONE` na drugu vrijednost);
   prikaz osoblju ide kroz zonu lokacije biznisa (`locations.timezone`, zadano `APP_DISPLAY_TIMEZONE=Europe/Sarajevo`).
   Raniji nalaz iz PLAN-DEPLOY-OBJAVA (hardkodirano Europe/Sarajevo) je u main-u ispravljen. Termini su rezervacije:
   nakon prvog testnog termina provjeri da sat u panelu, e-mail podsjetniku i ICS feedu pokazuje isto lokalno vrijeme.
2. **Hostovi**: u produkciji aplikacija prihvata samo Host iz `APP_URL` + `www.` (`trustHosts` u `bootstrap/app.php`).
   Privremena sslip.io adresa NE radi dok `APP_URL` ne pokazuje na nju; smoke test pokretati na pravom domenu.
3. **DB rola**: `DB_USERNAME` mora biti `termini_app` (NOSUPERUSER NOBYPASSRLS) iz `platform/db/bootstrap.sql`.
   Coolify-jev korisnik je superuser i tiho gasi RLS. `deploy:check` to hvata. Ovo je blokirajuće.
4. **Widget**: `https://nadjitermin.com/widget.js` je statički fajl iz `platform/public/` (ulazi u sliku). Ugrađuje se na
   tuđe sajtove, pa Cloudflare cache/Rocket Loader/minify NE smiju prepravljati taj fajl (isključi za `/widget.js`).
   CORS za `/public/widget/{slug}` ide po origin-ima koje biznis registruje na lokaciji (nema globalne liste).
5. **Staro `DentalHub` nasljeđe**: GUC `termini.organization_id` i rola `termini_app` su namjerna imena (ne mijenjati).
6. **Kanali (Telegram/Viber/WhatsApp/SMS) su isključeni** i nisu neophodni za start; e-mail je jedini obavezni kanal
   (MFA osoblja ide na e-mail, `STAFF_MFA_REQUIRED=true`). Bez ispravnog SMTP-a nije moguć prvi login osoblja.
7. **Fiskalizacija, online plaćanje, naplata pretplate i AI su isključeni** (zadano). Ne uključivati bez ugovora i DPIA.
8. **Pravni tekstovi** (`/uslovi-koristenja`, `/politika-privatnosti`, `/politika-kolacica`, `/obrada-podataka`, `/pravne-informacije`, `/zahtjev-podataka`) su nacrti dok advokat ne potvrdi. Zastavica `LEGAL_REVIEWED` (zadano `false`) pokazuje baner, noindex i upozorenje u admin panelu; vidi `docs/LEGAL.md`. Dok nisu revidirani, ne pozivati stvarne korisnike.
9. **Nema `keys:reencrypt` komande** u ovom repou: APP_KEY generiši jednom, prije prvih stvarnih podataka, i čuvaj u sefu.
10. **Sesije/queue na Redisu**: `QUEUE_CONNECTION=redis` je obavezno (Horizon). Pad `scheduler` servisa tiho zaustavlja
    podsjetnike i kreiranje mjesečnih audit particija (`audit:ensure-partitions`).
11. **Dockerfile nema `USER` direktivu**: FrankenPHP radi kao root unutar kontejnera (entrypoint radi `chown` nad
    `storage`, a Caddy sluša :80). Poznato ograničenje (isto kao u dental-saas); prelazak na non-root traži `setcap` i
    izmjenu entrypointa i NIJE rađen jer se ne može provjeriti bez builda. Ublažavanje: kontejner nema publish port,
    nema bind mount, `.env` nije u slici.

## 1. Preduslovi (ti, jednom)

- [ ] Hetzner server s instaliranim Coolify-jem, 2 vCPU / 4 GB minimum (build traži ~2 GB RAM; ClamAV ~1,5 GB RAM)
      i **swap** (PRETPOSTAVKA: isti zahtjev kao u mojpsihoterapeut runbook-u). Firewall: 80/443 javno, 22 samo tvoj IP.
- [ ] Domen `nadjitermin.com` registrovan; nameserveri na Cloudflare.
- [ ] GitHub repo povezan u Coolify (GitHub App ili deploy key). Napomena: GitHub Actions je blokiran billingom pa
      `deploy.yml` webhook ne radi; deploy se pokreće ručno ("Deploy" u Coolify UI).
- [ ] Odluke iz RELEASE-CHECKLIST.md sekcija C koje blokiraju deploy (mail provajder, naziv pravnog lica za env).

## 2. Resursi u Coolify-ju (isti Project i Environment za sve)

1. **PostgreSQL 17** (Coolify resurs ili managed): zabilježi ime baze, host (interni), port. Uključi **Scheduled backup**
   (vidi §7). Pazi: Coolify generiše vlastito ime baze i superuser korisnika; to NIJE `DB_USERNAME`.
2. **Redis 7** (Coolify resurs): zabilježi host i lozinku (`REDIS_PASSWORD`).
3. **Object storage** (S3-kompatibilan, EU; Hetzner Object Storage je PRETPOSTAVKA iz `.env.production.example`):
   bucket `termini-prod`, pristupni ključ samo za taj bucket. Bucket privatan.
4. **Aplikacija**: New Resource, Git repo, **Build Pack = Docker Compose**, Base Directory `/`,
   Docker Compose Location `/docker-compose.prod.yml`. Servisi: `migrate` (jednokratni), `app`, `worker`, `scheduler`,
   `termini-clamav`.
5. App i baza/Redis moraju biti na istoj Docker mreži (Coolify: "Connect To Predefined Network" ako je potrebno;
   simptom greške: `could not translate host name`).

## 3. Baza i rola (prije PRVOG deploya)

U Coolify PostgreSQL resursu otvori Terminal (kao superuser instance) i izvrši `platform/db/bootstrap.sql` nad TAČNOM bazom
na koju pokazuje `DB_DATABASE` (ekstenzije se kreiraju po bazi). Fajl nije u slici, pa sadržaj zalijepi ili ga kopiraj:

```bash
psql -U "$POSTGRES_USER" -d <IME_BAZE> \
     -v app_role=termini_app -v app_password="'JAKA-LOZINKA-BEZ-$-I-#'" \
     -f bootstrap.sql
```

Lozinka: bez `$` i bez razmaka pa `#` (Coolify/compose interpolacija skraćuje lozinku). Ista lozinka ide u `DB_PASSWORD`.
Provjera: `\du termini_app` prikazuje bez Superuser i bez Bypass RLS.

## 4. Environment varijable (Coolify, Environment Variables)

Izvor je `platform/.env.production.example`. Minimum za prvi start:

| Varijabla | Vrijednost |
|---|---|
| `APP_KEY` | `php artisan key:generate --show` (lokalno ili `docker run`); novi, nikad dev ključ; u sef |
| `APP_URL` | `https://nadjitermin.com` (obavezan; compose i entrypoint puca bez njega) |
| `APP_TIMEZONE` | `UTC` |
| `DB_HOST` / `DB_DATABASE` | interni host i ime baze iz Coolify resursa |
| `DB_USERNAME` / `DB_PASSWORD` | `termini_app` / lozinka iz §3 |
| `DB_SSLMODE` | `prefer` ili `disable` ako je baza na istoj privatnoj Docker mreži (PRETPOSTAVKA: Coolify Postgres zadano ne nudi TLS; `require` bi pao); `require` samo uz TLS na bazi |
| `REDIS_HOST` / `REDIS_PASSWORD` | iz Redis resursa |
| `CACHE_STORE`, `SESSION_DRIVER`, `QUEUE_CONNECTION` | `redis` |
| `SESSION_SECURE_COOKIE` | `true` |
| `FILESYSTEM_DISK`, `AWS_*` | `s3` + ključevi bucketa (ili `FILESYSTEM_DISK=local` za prvi test; tada je volume `app-storage` jedini izvor, uključi njegov backup) |
| `MAIL_*` | ispravan SMTP/API provajder (vidi §6); `MAIL_MAILER` NIJE `log` |
| `STAFF_MFA_REQUIRED` | `true` |
| `LEGAL_COMPANY_*`, `LEGAL_PRIVACY_EMAIL` | podaci pravnog lica (kad su potvrđeni) |
| `TELEGRAM/VIBER/WHATSAPP/SMS/MONRI/SKRILL/FISCALIZATION_*_ENABLED`, `MOBILE_PUSH_ENABLED`, `PAYMENTS_DEPOSIT_PAGE_ENABLED`, `CALENDAR_SYNC_GOOGLE_ENABLED` | `false`; `ANTHROPIC_API_KEY` i `SUBSCRIPTION_BILLING_DRIVER` prazni |
| `DEMO_SEED_ALLOW` | `false` |
| `SENTRY_DSN` | EU projekat (opciono ali preporučeno) |

Napomena: `SERVER_NAME` se ne postavlja na `https://...` (ostaje `:80` iz compose fajla). Ne stavljaj `$` u vrijednosti.

## 5. Domen, Cloudflare, TLS

1. Cloudflare DNS: `A nadjitermin.com` na IP Hetzner servera, `CNAME www` na `nadjitermin.com`; TTL 300;
   **DNS only (siva) dok Let's Encrypt ne izda certifikat** (ACME HTTP-01 ne prolazi kroz proxy).
2. Coolify, servis `app`, polje Domains: `https://nadjitermin.com,https://www.nadjitermin.com` (sa šemom, bez kose crte na kraju).
   Domen ide SAMO na `app`, ne na worker/scheduler (simptom: `no available server`). www na apex 301 (Coolify opcija
   "Redirect" je PRETPOSTAVKA; alternativno Cloudflare Redirect Rule).
3. Deploy, sačekaj certifikat (provjeri `https://nadjitermin.com/up`).
4. Tek tada u Cloudflare uključi proxy (narandžasta) i SSL/TLS mod **Full (strict)**. Uključi Always Use HTTPS.
5. Cloudflare pravila: Cache Rule "bypass" za `/widget.js`, `/practice*`, `/platform*`, `/klijent*`, `/public/*`, `/staff/*`;
   WAF rate limiting na `/practice/login`, `/platform/login`, `/klijent/prijava`, `/staff/token` (aplikacija ima i
   vlastiti throttle). Isključi Rocket Loader i Auto Minify za JS.
6. `trustProxies('*')` je podešen u aplikaciji. PRETPOSTAVKA: iza Cloudflarea + Traefika `X-Forwarded-For` nosi klijentov IP;
   provjeri nakon uključenja proxyja da rate limiter ne računa sve korisnike kao jednu IP adresu (npr. 5 pogrešnih
   prijava s jednog uređaja ne smije zaključati druge).

## 6. E-mail (obavezno prije prvog logina osoblja)

SPF, DKIM, DMARC u Cloudflare DNS-u za domen pošiljaoca (`no-reply@nadjitermin.com`); vrijednosti daje provajder
(Brevo/SendGrid/Mailgun/SMTP; izbor je odluka vlasnika, RELEASE-CHECKLIST C). DMARC start: `v=DMARC1; p=none; rua=mailto:dmarc@nadjitermin.com`.
Test: pošalji probni e-mail (`php artisan tinker`, `Mail::raw(...)`) i provjeri From, linkove i prolaz SPF/DKIM (npr. mail-tester).

## 7. Redoslijed deploya i komande

1. Prvi deploy iz Coolify UI ("Deploy"). Redoslijed koji compose sam provodi: build slike (Node stage za Vite,
   `composer install --no-dev --optimize-autoloader` u vendor stage-u, `filament:assets`), zatim `migrate` servis
   izvršava `php artisan migrate --force`, tek poslije `app` (entrypoint: preflight env, čekanje baze, `storage:link`,
   `config:cache`, `event:cache`, `route:cache`, `view:cache`, `filament:cache-components`), pa `worker` (Horizon)
   i `scheduler` (`schedule:work`). Post-deployment command u Coolify-ju ostaviti PRAZAN (migracija je već servis).
2. Seed referentnih podataka (praznici i geo šifarnik; NE demo podaci). Jednom, u terminalu servisa `app`:
   ```bash
   php artisan db:seed --force          # DatabaseSeeder = PublicHolidaySeeder + GeoReferenceSeeder
   ```
   `DemoSeeder` se NE poziva iz `DatabaseSeeder` i u produkciji odbija rad dok `DEMO_SEED_ALLOW` nije true.
   Role/dozvole nisu zasebni seederi (PRETPOSTAVKA: nastaju migracijama/kodom; potvrdi `deploy:check` i prvim loginom).
3. Audit particije i gate:
   ```bash
   php artisan audit:ensure-partitions
   php artisan deploy:check             # mora završiti "Release gate prosao" (exit 0)
   ```
4. Prvi platform admin: `php artisan platform-admin:create <email>` (lozinka se unosi skriveno, dva puta, najmanje 12 znakova; ne
   prima se kao argument pa ne ostaje u shell historiji). Postojeci nalog se mijenja samo uz `--promote` (dodjeljuje oznaku, lozinka ostaje).
   Zatim `php artisan users:mfa <email>` prikazuje stanje MFA.
5. Smoke test sa svoje mašine: `scripts/smoke.sh https://nadjitermin.com` (svi FAIL moraju nestati; WARN pregledati).
6. Ručni smoke (sintetički podaci): login `/platform` i `/practice` (e-mail kod stiže), kreiranje probnog biznisa
   (lokacija BEZ radnog vremena je namjerno nevidljiva u pretrazi), rezervacija na `/biznisi/<slug>/zakazi`,
   widget na probnoj HTML stranici, upload dokumenta (ClamAV mora biti healthy), obrada reda (Horizon), podsjetnik.
   Obriši probne podatke.
7. Svaki idući deploy: backup baze PRIJE (migracije nisu reverzibilne rollbackom koda), pa "Deploy".
   `php artisan queue:restart` nije potreban jer se kontejneri worker/scheduler ponovo kreiraju (Horizon: `horizon:terminate`
   ako restartuješ samo worker).

### Rollback plan

- Kod: u Coolify Deployments izaberi prethodni uspješni deploy i "Redeploy" (ili revert commit + deploy).
- Šema: rollback koda NE vraća šemu. Migracije su aditivne prema dostupnim zapisima, ali ne pretpostavljaj to:
  ako novi release donese neželjenu migraciju, vrati bazu iz backupa/PITR-a (odluka s gubitkom podataka od backupa do sada),
  zatim deploy prethodnog koda. Ne pokretati `migrate:rollback` u produkciji bez pregleda `down()` metoda.
- Ako `migrate` padne, novi `app` se ne podiže i stari nastavlja servirati. Log: u Coolify logu servisa `migrate`.
- Dijagnostika neuspjelog boota: `docker run --rm -v <projekat>_app-storage:/s alpine tail -40 /s/logs/boot.log`.

## 8. Backup, monitoring, logovi

- **Backup baze**: Coolify PostgreSQL resurs, Scheduled Backups, dnevno ili češće, destinacija S3 na ODVOJENOM nalogu/bucketu
  od aplikacijskog bucketa; retencija npr. 30 dana (PRETPOSTAVKA: preporuka, ne mjereno). Alternativa: cron `pg_dump -Fc`
  na hostu. **Restore drill** (vraćanje u praznu bazu + `deploy:check`) prije prvih stvarnih podataka; zabilježi datum.
- **Backup priloga**: S3 s verzionisanjem ili replikacijom; ako `FILESYSTEM_DISK=local`, backup volumena `app-storage`.
- **APP_KEY** čuvaj odvojeno od backupa (šifrovana polja su bez njega nečitljiva).
- **Uptime**: eksterni monitor (UptimeRobot / Better Stack / Uptime Kuma, izbor je tvoj) na `https://nadjitermin.com/up`
  svaka 1-5 min, alarm na e-mail/telefon. `/up` namjerno ne provjerava bazu; dodatno monitoriraj naslovnu stranicu.
- **Sentry** (EU regija) preko `SENTRY_DSN`; alarm za queue failure (Horizon `failed jobs`).
- **Logovi**: `LOG_CHANNEL=stderr` šalje u Docker/Coolify logove; Docker log retencija je na nivou Docker daemona
  (PRETPOSTAVKA: podesi `max-size`/`max-file` u `/etc/docker/daemon.json` na hostu, npr. 10m x 5). Aplikacijski log
  ne smije sadržavati lične podatke; boot log je u volumenu `app-storage`.
- Alarm za nezdrav kontejner: sam healthcheck nikoga ne budi; koristi Coolify notifikacije (Discord/Telegram/e-mail).

## 9. Poznate stvari koje nisu riješene ovim dokumentom

- Non-root korisnik u slici (§0.11), `RLS_TABLES` u `DeployCheck` ima samo 3 tabele (DEPLOYMENT.md), Docker build nije
  izvršen u ovom radu (spor računar), compose je samo sintaksno validiran (`docker compose config`).
