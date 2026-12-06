-- ============================================================
-- Bootstrap baze — pokreće se JEDNOM, prije prvog `php artisan migrate`
-- ============================================================
--
-- Ovdje je SAMO ono što `artisan migrate` fizički ne može uraditi jer traži superusera.
-- Sve ostalo — tabele, indeksi, RLS politike, particije, privilegije nad audit logom — ide kroz
-- migracije, gdje mu je i mjesto (ADR-0013: migracije su izvor istine).
--
-- Pokretanje (Coolify → PostgreSQL resurs → Terminal), kao superuser te instance:
--
--   psql -U "$POSTGRES_USER" -d <BAZA> \
--        -v app_role=dentalhub_app -v app_password="'JAKA-LOZINKA'" \
--        -f db/bootstrap.sql
--
-- `app_role` i `app_password` moraju odgovarati DB_USERNAME/DB_PASSWORD iz Coolify env-a. Ako
-- rola već postoji (npr. Coolify ju je sam kreirao uz bazu), skripta je NE dira osim što potvrdi
-- atribute — vidi sekciju 1. Lozinka ide kroz -v (sa jednostrukim navodnicima UNUTAR vrijednosti,
-- kao gore) da ne završi u fajlu ni u gitu.
--
-- Ime baze NIJE pretpostavljeno: Coolify generiše svoje (npr. `mojzubar_db`), pa `-d` mora biti
-- tačno ona baza na koju pokazuje DB_DATABASE — ekstenzije se kreiraju PO BAZI, ne po instanci.

\set ON_ERROR_STOP on

-- Default za `app_role` ako nije proslijeđen kroz -v.
\if :{?app_role}
\else
  \set app_role dentalhub_app
\endif

-- ------------------------------------------------------------
-- 1. Aplikaciona rola
-- ------------------------------------------------------------
--
-- ZAŠTO OVO NIJE MIGRACIJA: migracija se izvršava KAO ova rola. Ne može kreirati samu sebe —
-- konekcija mora postojati prije nego ijedna migracija krene.
--
-- ZAŠTO NE KORISTITI Coolify-jev DB korisnik: njega Postgres slika kreira kroz `POSTGRES_USER`,
-- što ga čini superuserom (`rolsuper = true`, `rolbypassrls = true`). Superuser i BYPASSRLS role
-- zaobilaze Row-Level Security U POTPUNOSTI — uključujući `FORCE ROW LEVEL SECURITY`. Sve bi
-- izgledalo ispravno: politike postoje, upiti prolaze, podaci se vraćaju. Samo što tenant
-- izolacije ne bi bilo (Ustav §3). To je jedini razlog zašto ova rola postoji.
--
-- Rola JESTE vlasnik tabela i JESTE ta pod kojom aplikacija radi — to je svjesna odluka. RLS na
-- vlasnika svejedno važi zahvaljujući `FORCE ROW LEVEL SECURITY` iz migracije
-- 0001_01_01_000013 (izmjereno na PostgreSQL 17: upit bez `dentalhub.organization_id` vraća 0
-- redova i kad rola posjeduje tabelu). Cijena te odluke je zapisana u
-- docs/operations/DEPLOYMENT.md § Jedna aplikaciona rola.
SELECT format('CREATE ROLE %I LOGIN NOSUPERUSER NOBYPASSRLS NOCREATEDB NOCREATEROLE', :'app_role')
WHERE NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = :'app_role') \gexec

ALTER ROLE :"app_role" WITH PASSWORD :app_password;

-- Idempotentno i za slučaj da je rola ranije kreirana ručno ili od strane Coolify-ja sa pogrešnim
-- atributima. Ovo je jedini uslov iz cijelog fajla koji, ako je pogrešan, tiho gasi multi-tenant
-- izolaciju — zato se postavlja bezuslovno, a ne samo pri kreiranju.
ALTER ROLE :"app_role" WITH NOSUPERUSER NOBYPASSRLS NOCREATEDB NOCREATEROLE;

-- Vlasništvo nad šemom — bez ovoga `artisan migrate` pada na prvoj tabeli sa
-- "permission denied for schema public" (od PostgreSQL-a 15 nova baza ne daje `CREATE` na
-- `public` svima).
ALTER SCHEMA public OWNER TO :"app_role";

-- ------------------------------------------------------------
-- 2. Ekstenzije
-- ------------------------------------------------------------
--
-- Migracija 0001_01_01_000001 radi `CREATE EXTENSION IF NOT EXISTS` za svih pet, pa ih ovdje
-- samo pretiče. Bez ovoga prvi `migrate` pada: `CREATE EXTENSION` za NETRUSTED ekstenziju traži
-- superusera, a `dentalhub_app` to namjerno nije.
--
-- Provjereno na PostgreSQL 17 (`pg_available_extension_versions.trusted`):
--   pgcrypto, btree_gist, citext, cube -> trusted (rola bi ih mogla i sama)
--   earthdistance                      -> NIJE trusted  <- zbog ove je cijela sekcija ovdje
--
-- earthdistance zavisi od cube, pa redoslijed nije proizvoljan.
CREATE EXTENSION IF NOT EXISTS pgcrypto;
CREATE EXTENSION IF NOT EXISTS btree_gist;
CREATE EXTENSION IF NOT EXISTS citext;
CREATE EXTENSION IF NOT EXISTS cube;
CREATE EXTENSION IF NOT EXISTS earthdistance;

-- ------------------------------------------------------------
-- 3. Dokaz
-- ------------------------------------------------------------
--
-- Oba moraju biti `f`. Isto provjerava `php artisan deploy:check` nakon deploya.

SELECT rolname, rolsuper, rolbypassrls
FROM pg_roles
WHERE rolname = :'app_role';
