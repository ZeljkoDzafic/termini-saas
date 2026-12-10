# Deployment — Termini

Ovaj dokument je referenca iz `.github/workflows/deploy.yml`, `docker-compose.prod.yml`,
`platform/Dockerfile`, `platform/docker/entrypoint.sh`, `platform/app/Console/Commands/DeployCheck.php`
i više migracija/testova (sekcije se citiraju imenom, zato ih ne preimenuj bez pretrage).
Pregled stavki za go-live je u [PRODUCTION.md](PRODUCTION.md), obavještajni kanali u
[NOTIFICATIONS.md](NOTIFICATIONS.md).

Napomena: ovo je opis stanja u repou, sastavljen iz `deploy.yml`, `ci.yml`, `docker-compose.prod.yml`,
`Dockerfile`, `entrypoint.sh`, `db/bootstrap.sql` i `DeployCheck`. Nije provjeren na živom Coolify
okruženju — prije prvog produkcijskog deploya potvrdi ga na stvarnoj instanci.

## Minimalna produkcijska topologija

Ciljno okruženje je Coolify (Docker Compose build pack) na Hetzner serveru. Compose fajl je
`docker-compose.prod.yml` u korijenu repoa; lokalni razvoj koristi `docker-compose.yml`.

| Komponenta | Gdje | Napomena |
|---|---|---|
| `app` | compose servis | FrankenPHP, sluša običan HTTP na `:80`; TLS terminira Coolify-ev Traefik ispred kontejnera. Healthcheck `GET /up`. |
| `worker` | compose servis | `php artisan horizon`; kreće tek kad je `app` healthy. |
| `scheduler` | compose servis | `php artisan schedule:work`; healthcheck je `pgrep`. |
| `migrate` | compose servis (jednokratni) | `php artisan migrate --force`, `restart: "no"`; `app` kreće tek kad `migrate` uspješno završi. |
| `termini-clamav` | compose servis | antivirus za otpremljene dokumente (`CLAMAV_HOST=termini-clamav`). |
| PostgreSQL 17 | ODVOJENO (managed ili Coolify resurs) | s backupom/PITR-om. Nije u compose fajlu namjerno. |
| Redis | ODVOJENO | queue (obavezno), cache/sesije (preporučeno). |
| Object storage (S3-kompatibilan) | ODVOJENO | `FILESYSTEM_DISK=s3`. |

Zašto baza i Redis nisu u istom compose fajlu: redeploy aplikacije ne smije moći restartovati ili
obrisati bazu. `DB_HOST`, `REDIS_HOST` i `AWS_*` varijable pokazuju na te odvojene servise.

Svi servisi dobijaju env kroz `env_file: .env` sekciju. Coolify pokreće
`docker compose --env-file ...`, ali taj flag samo supstituira varijable unutar compose fajla i ne
ubacuje ih u kontejnere; bez `env_file` aplikacija nema ni `DB_HOST` ni `APP_KEY`.
Popis varijabli: `platform/.env.production.example`.

## Imenovanje (rename DentalHub -> Termini)

Repo je nastao iz `dental-saas` jezgra. Zaostala imena su ujednačena na `termini`:

| Gdje | Prije | Sada |
|---|---|---|
| `platform/composer.json` `name` | `dentalhub/platform` | `termini/platform` |
| `platform/Dockerfile` entrypoint | `dentalhub-entrypoint` | `termini-entrypoint` |
| CI Postgres servis (`.github/workflows/ci.yml`) | `POSTGRES_USER=dentalhub`, baze `dentalhub*` | `termini`, baze `termini`, `termini_testing`, `termini_migrated`, `termini_reference` |
| `platform/dev` (lokalni wrapper) | `dentalhub-app:local`, `dh-pg`, korisnik `dentalhub` | `termini-app:local`, `tm-pg`, korisnik `termini` |

Šta ovo znači za deploy:

- Entrypoint je interno ime unutar slike. `docker-compose.prod.yml` ga ne spominje (servisi
  mijenjaju samo `command:`), pa Coolify konfiguracija ne treba izmjenu.
- CI korisnik/baze žive samo u CI kontejneru. `phpunit.xml` i `.env.example` su već koristili
  `termini` / `termini_testing`, pa je raniji `dentalhub` Postgres servis u CI-ju bio nesaglasan s
  njima; sada su usklađeni.
- Produkcijski korisnik baze je `termini_app` (vidi dolje), što se ovim nije mijenjalo.
- ICS feedovi koriste novi `UID` domen (`@nadjitermin.com`); pretplatnici na stare feedove mogu jednom
  vidjeti duple stavke dok se kalendar ne osvježi.

## Jedna aplikaciona rola

Aplikacija radi kao JEDNA PostgreSQL rola koja je ujedno vlasnik tabela i pokreće migracije kroz
običan `artisan migrate`. Rola se kreira jednom skriptom `platform/db/bootstrap.sql`, kao superuser
instance, prije prvog `migrate`:

```bash
psql -U "$POSTGRES_USER" -d <BAZA> \
     -v app_role=termini_app -v app_password="'JAKA-LOZINKA'" \
     -f db/bootstrap.sql
```

Pravila:

- Rola MORA biti `NOSUPERUSER NOBYPASSRLS`. Superuser i BYPASSRLS role zaobilaze Row Level
  Security u potpunosti, uključujući `FORCE ROW LEVEL SECURITY`: politike bi postojale, upiti bi
  prolazili, a tenant izolacije ne bi bilo.
- `DB_USERNAME` / `DB_PASSWORD` u Coolify env-u moraju odgovarati rolama iz skripte.
  NE koristi Coolify-jev DB korisnik (nastaje kroz `POSTGRES_USER` i jest superuser).
- Skripta je idempotentna i bezuslovno ponovo postavlja `NOSUPERUSER NOBYPASSRLS`.
- Skripta preventivno kreira ekstenzije koje rola sama ne može (`earthdistance` nije "trusted");
  ostalo (tabele, RLS, particije) rade migracije.

RLS važi i za vlasnika tabela zbog `FORCE ROW LEVEL SECURITY` (migracija `0001_01_01_000013`):
upit bez postavljene varijable `termini.organization_id` vraća 0 redova.

## Šta se ovom odlukom svjesno prihvata

Vlasnik tabele može, za razliku od običnog korisnika, izvršiti `DISABLE ROW LEVEL SECURITY`,
`DROP TRIGGER`, `ALTER TABLE ... DISABLE TRIGGER` i `DROP TABLE`. Zaštite koje se oslanjaju na
rolu bez vlasništva stoga nisu apsolutne:

- RLS i FORCE RLS su zaštita od greške u kodu (zaboravljen filter, sirovi upit), ne od
  napadača koji ima punu kontrolu nad aplikacionom DB rolom. Čuvaj `DB_PASSWORD` kao tajnu.
- `access_audit_logs` je append-only kroz trigger (migracija `0001_01_01_000021`), koji važi bez
  obzira na vlasništvo i na svaku buduću particiju. Trigger ne štiti od `DROP TRIGGER` / `DROP
  TABLE` nad tabelom pod vlasničkom rolom. `REVOKE` iz ranije migracije ostaje kao drugi sloj
  ako aplikacija ikad prestane biti vlasnik.
- Kompenzacija je operativna: `php artisan deploy:check` (niže), backup/PITR i ograničen pristup
  produkcijskim tajnama.

## Aplikaciona DB rola i RLS

Sažetak provjera koje `deploy:check` radi nad tom ulogom (sve su read-only):

1. rola nije superuser i nema BYPASSRLS;
2. tabele koje navodi `DeployCheck::RLS_TABLES` imaju RLS ENABLE + FORCE i barem jednu politiku
   (u kodu su trenutno `organization_patient_records`, `documents`, `appointments`; popis je
   potrebno uskladiti s migracijama kad se dodaju nove tenant-owned tabele);
3. živa fail-closed provjera: čitanje zaštićene tabele bez `termini.organization_id` mora vratiti 0
   redova.

Za svaku novu tenant-scoped tabelu vrijedi AGENTS.md pravilo 2 (RLS politika + test izolacije).

## Release gate

Gate se sastoji od CI-ja (prije deploya) i `deploy:check` (poslije deploya).

### CI (`.github/workflows/ci.yml`) mora biti zelen na `main`

| Job | Šta provjerava |
|---|---|
| `quality` | `composer audit`, `vendor/bin/pint --test`, `vendor/bin/phpstan analyse` (Larastan, level max), migracija test baze, `vendor/bin/phpunit` (uključuje tenant-isolation testove). |
| `assets` | `npm ci`, `npm audit --omit=dev --audit-level=high`, `npm run build` (Vite/Tailwind). |
| `database` | Laravel migracije naspram `db/schema.sql` — strukturni drift check (tabele, kolone, constraint-i, indeksi, RLS politike). Migracije su izvor istine, `db/schema.sql` je snapshot (ADR-0013). |
| `secrets` | gitleaks nad cijelom historijom. |

`deploy.yml` se pokreće tek kad `CI` workflow završi uspješno na `main` (`workflow_run`), nikad
direktno na push.

### `php artisan deploy:check` (u Coolify terminalu, nakon deploya)

Izlazni kod 0 ako nema FAIL-ova; WARN ne obara gate.

FAIL uslovi: `APP_ENV=production`, `APP_DEBUG=false`, postavljen `APP_KEY`, `APP_URL` je `https://`
bez placeholdera i `localhost`, `SESSION_SECURE_COOKIE=true`, `STAFF_MFA_REQUIRED=true`,
`QUEUE_CONNECTION=redis` (Horizon sluša samo redis), DB rola bez SUPERUSER/BYPASSRLS, RLS na
tabelama iz `RLS_TABLES`, fail-closed provjera, postojanje particija `access_audit_logs_YYYY_MM`
za tekući i sljedeći mjesec, Redis odgovara na PING.

WARN: `CACHE_STORE` i `SESSION_DRIVER` nisu `redis` (rade i kao `database`, samo sporije).

Mjesečne audit particije kreira zakazana komanda `audit:ensure-partitions` (dnevno u 03:00).
Zato `scheduler` servis mora raditi; njegov pad tiho zaustavlja i podsjetnike i kreiranje particija.

### Fiskalizacija

Nijedna jurisdikcija nije uključena po defaultu (`config/fiscalization.php`), i to je namjerno
fail-closed: fiskalizacija za neintegrisanu jurisdikciju mora pasti, ne tiho "uspjeti". Prije
uključenja bilo koje jurisdikcije, protokol, obavezna polja, poreske oznake (`tax_label` /
`vat_label`) i naziv generičke stavke (`FISCALIZATION_RS_GENERIC_ITEM_NAME`, default `Usluga`)
mora potvrditi ovlašteni serviser / poreska uprava.

## Coolify

1. Novi resurs: Docker Compose, Base Directory `/`, compose fajl `docker-compose.prod.yml`;
   domen se dodjeljuje servisu `app`. Traefik labele i TLS dodaje Coolify.
2. Env varijable: prema `platform/.env.production.example`. Ne postavljaj `SERVER_NAME` na
   `https://...` (Caddy bi tražio vlastiti certifikat i pravio redirect petlju iza proxyja);
   `APP_URL` ide kroz Coolify env.
3. PostgreSQL i Redis: odvojeni resursi u istoj Coolify mreži (ili managed servis). Prije prvog
   deploya pokreni `db/bootstrap.sql` (vidi "Jedna aplikaciona rola").
4. Secrets za `deploy.yml`: `COOLIFY_WEBHOOK_URL` i `COOLIFY_WEBHOOK_TOKEN` (GitHub Actions
   secrets). Ako URL nije postavljen, korak se preskače uz upozorenje u logu (ne obara build).
5. Migracije: kontrolisan release korak kroz servis `migrate` u compose fajlu, a NE kroz entrypoint
   (restart petlja koja migrira na svakom padu je anti-pattern, a tri kontejnera bi migrirala
   paralelno). Ako migracija padne, novi `app` se ne podiže i stari nastavlja servirati.
6. Health: `GET /up` vraća samo `{"status":"ok"}` i namjerno ne provjerava bazu, Redis ni queue
   (da zakašnjenje baze ne pretvori degradaciju u potpun ispad). Healthcheck koristi `127.0.0.1`,
   ne `localhost` (Caddy sluša samo IPv4 loopback).
7. Dijagnostika neuspjelog boota: entrypoint piše `storage/logs/boot.log` na named volume
   `app-storage`:
   `docker run --rm -v <projekat>_app-storage:/s alpine tail -40 /s/logs/boot.log`.
8. Nakon deploya: `php artisan deploy:check` mora proći.

### Boot sekvenca kontejnera (`platform/docker/entrypoint.sh`)

`APP_PRODUCTION_BOOT=true` (default u produkciji): preflight obaveznih varijabli (`APP_KEY`,
`APP_URL`, `DB_HOST`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`), čekanje baze do ~120 s sa
stvarnom PDO porukom, zatim opcioni koraci (`storage:link`, config/route/view cache) koji ne
obaraju boot. Lokalni `docker-compose.yml` postavlja `APP_PRODUCTION_BOOT=false` (dodano uz ovu izmjenu; ranije je komentar u entrypointu to tvrdio, a compose nije).

## Poznate rupe / za provjeru

- Dokument nije verifikovan na živom Coolify okruženju (vidi napomenu na početku).
- `RLS_TABLES` u `DeployCheck` sadrži tri tabele; ako je potrebna šira pokrivenost, proširi popis
  i test `DeployCheckTest`.
- Taskovi `P1-03` / `P1-04` (Coolify projekat, `deploy:check` zelen na serveru) u
  `.specify/specs/003-termini-na-dental-jezgru/tasks.md` još nisu urađeni.


## Prebacivanje na nadjitermin.com

Koraci za vlasnika (kod je spreman: ime, ICS UID, widget i e-mail adresa već koriste `nadjitermin.com`).

1. **Domen**: registrovati `nadjitermin.com` (i po želji `nadjitermin.ba`, `.rs`, `.hr` kao preusmjerenja).
2. **DNS** (kod registrara ili Cloudflarea): `A`/`AAAA` za `nadjitermin.com` na Coolify server; `CNAME www` na `nadjitermin.com`.
3. **Coolify**: u servisu `app` postaviti domen `https://nadjitermin.com` (Let's Encrypt automatski); dodati `https://www.nadjitermin.com`
   sa redirectom na apex (301). `SERVER_NAME` u compose fajlu ostaje `:80`. Stari host (ako je ikad postojao) ostaje samo kao 301 na novi.
4. **Env varijable** (Coolify): `APP_URL=https://nadjitermin.com`, `APP_NAME="NađiTermin"`, `MAIL_FROM_ADDRESS=no-reply@nadjitermin.com`,
   `MAIL_FROM_NAME="${APP_NAME}"`, `SESSION_SECURE_COOKIE=true`, `SESSION_DOMAIN=` (prazno), `PAYMENTS_BRAND_NAME=NađiTermin`,
   `INFOBIP_SENDER_ID=NadjiTermin` (do 11 znakova; mora biti registrovan kod operatera), `VIBER_SENDER_NAME=NađiTermin`.
   U produkciji aplikacija prihvata samo Host `nadjitermin.com` i `www.nadjitermin.com` (`trustHosts` u `bootstrap/app.php`).
   Sanctum `stateful` je namjerno prazan (nema SPA/cookie moda), pa nema posebne CORS/Sanctum domene; CORS za widget ide po
   origin-ima koje biznis registruje na lokaciji.
5. **E-mail DNS** (za domenu pošiljaoca, kod provajdera e-pošte): `SPF` (`v=spf1 include:<provajder> ~all`), `DKIM` (CNAME/TXT koje daje
   provajder), `DMARC` (`_dmarc` TXT, počni sa `v=DMARC1; p=none; rua=mailto:dmarc@nadjitermin.com`, pa pooštri na `quarantine`),
   `MX` za `nadjitermin.com` ako se prima pošta (`platform@`, `dmarc@`).
6. **Integracije**: u Google Cloud OAuth (kalendar) dodati redirect `https://nadjitermin.com/kalendar/google/povratak`; webhook URL-ovi
   (Telegram: `php artisan telegram:setup`, Viber, Monri/Skrill callbackovi) ponovo registrovati na novom hostu.
7. **Provjera**: `php artisan deploy:check`, otvoriti `/manifest.webmanifest`, `/robots.txt`, poslati probni e-mail i provjeriti
   `From`, linkove i SPF/DKIM/DMARC prolaz (npr. mail-tester).
8. **Widget**: snippet je sada `<script src="https://nadjitermin.com/widget.js" data-nadjitermin="<slug>" async></script>`;
   `data-termini` i `data-dentalhub` i dalje rade.
