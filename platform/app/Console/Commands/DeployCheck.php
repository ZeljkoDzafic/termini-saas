<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Throwable;

/**
 * Release gate iz docs/operations/DEPLOYMENT.md pretvoren u jednu komandu koja se pokrece u
 * Coolify terminalu nakon deploya (`php artisan deploy:check`).
 *
 * Postojao je kao spisak rucnih `psql` upita u LAUNCH-CHECKLIST.md — a rucna provjera koja se
 * radi jednom, pri prvom deployu, ne hvata regresiju pri petom (npr. neko promijeni DB_USERNAME
 * na superusera "da migracija prodje" i tiho ugasi RLS za cijelu platformu).
 *
 * Sve provjere su READ-ONLY. Komanda NE mijenja stanje, pa je bezbjedna za ponavljanje i za
 * pokretanje nad produkcijom.
 *
 * Izlazni kod: 0 ako su svi FAIL uslovi cisti, 1 ako bilo koji padne. Upozorenja (WARN) ne
 * obaraju izlazni kod — to su stvari koje treba vidjeti, ali koje nisu blocker.
 */
final class DeployCheck extends Command
{
    protected $signature = 'deploy:check';

    protected $description = 'Provjerava produkcijski release gate (DB rola/RLS, audit particije, konfiguracija)';

    /**
     * Sve tenant tabele sa RLS (ENABLE + FORCE + politika). Lista je provjerena testom
     * `RlsCoverageTest` naspram information_schema: svaka tabela sa kolonom `organization_id`
     * mora biti ovdje ili u SCOPE_ONLY_TABLES, pa nova tenant tabela bez RLS-a obara CI.
     *
     * @var list<string>
     */
    public const RLS_TABLES = [
        'api_keys',
        'appointment_attendees',
        'appointment_deposits',
        'appointment_series',
        'appointments',
        'booking_links',
        'bulk_messages',
        'calendar_connections',
        'calendar_event_links',
        'calendar_feed_tokens',
        'client_notes',
        'client_packages',
        'client_segments',
        'client_tag_assignments',
        'client_tags',
        'commission_rules',
        'crm_settings',
        'custom_presets',
        'dining_areas',
        'dining_tables',
        'document_links',
        'documents',
        'engagement_schedules',
        'fiscal_item_codes',
        'fiscal_outbox',
        'fiscal_receipts',
        'fiscal_settings',
        'intake_consents',
        'inventory_items',
        'inventory_movements',
        'invoice_installments',
        'invoice_lines',
        'invoices',
        'location_closures',
        'location_languages',
        'location_opening_hours',
        'locations',
        'loyalty_ledger',
        'marketing_consents',
        'message_templates',
        'message_threads',
        'messages',
        'notification_log',
        'organization_memberships',
        'organization_patient_records',
        'package_redemptions',
        'patient_intakes',
        'payments',
        'practice_media',
        'practice_notices',
        'practice_relationships',
        'practice_team_members',
        'preset_applications',
        'preset_forms',
        'price_items',
        'provider_absences',
        'provider_engagements',
        'public_profiles',
        'resource_blocks',
        'resources',
        'reviews',
        'service_packages',
        'service_phases',
        'service_variants',
        'services',
        'sponsored_campaigns',
        'staff_invitations',
        'subscription_payments',
        'subscriptions',
        'table_adjacencies',
        'table_dwell_rules',
        'table_guest_keys',
        'table_reservations',
        'table_settings',
        'table_shifts',
        'table_waitlist_entries',
        'voucher_templates',
        'voucher_transactions',
        'vouchers',
        'waitlist_entries',
    ];

    /**
     * Tabele sa `organization_id` koje (zasad) NEMAJU RLS: izolaciju drzi Eloquent scope + policy.
     * Razlog: citaju ih javni tokovi bez tenant konteksta (imenik, javni booking, platni
     * webhookovi, queue poslovi) pa bi RLS bez zasebne cross-tenant politike pokvario produkciju.
     * Svaka stavka je otvoren dug (docs/product/RLS-COVERAGE.md); deploy:check ih ispisuje kao
     * upozorenje, ne kao blocker.
     *
     * @var list<string>
     */
    public const SCOPE_ONLY_TABLES = [];

    private int $failures = 0;

    public function handle(): int
    {
        $this->failures = 0;

        $this->checkAppConfig();
        $this->checkDatabaseRole();
        $this->checkRowLevelSecurity();
        $this->checkRlsIsFailClosed();
        $this->checkAuditPartitions();
        $this->checkRedis();
        $this->checkPrivacyJobs();

        $this->newLine();

        if ($this->failures > 0) {
            $this->error("Release gate NIJE prosao: {$this->failures} provjera pala.");

            return self::FAILURE;
        }

        $this->info('Release gate prosao.');

        return self::SUCCESS;
    }

    private function checkAppConfig(): void
    {
        $this->components->info('Konfiguracija aplikacije');

        $this->assert('APP_ENV je production', config('app.env') === 'production');

        // AGENTS.md pravilo 7 / .env.production.example: debug stranica ispisuje env varijable
        // (dakle DB lozinku, APP_KEY, tokene kanala) svakom ko izazove izuzetak.
        $this->assert('APP_DEBUG je false', config('app.debug') === false);

        // Bez APP_KEY sve *_enc kolone (klinicki podaci) su necitljive, a sesije nevalidne.
        $this->assert('APP_KEY je postavljen', $this->configString('app.key') !== '');

        $appUrl = $this->configString('app.url');
        $this->assert(
            'APP_URL je https i bez placeholdera',
            str_starts_with($appUrl, 'https://') && ! str_contains($appUrl, '[DOMEN]') && ! str_contains($appUrl, 'localhost'),
            $appUrl === '' ? 'prazan' : $appUrl,
        );

        // Iza Coolify/Traefik TLS-a; bez ovoga sesijski cookie ide i preko obicnog HTTP-a.
        $this->assert('SESSION_SECURE_COOKIE je true', config('session.secure') === true);
        // Klinicki podaci: osoblje se u panel prijavljuje sa drugim faktorom (kod na e-mail).
        $this->assert('STAFF_MFA_REQUIRED je true', config('auth.staff_mfa_required') === true);

        // ADR T-0006: aplikacija i sesija baze moraju dijeliti istu zonu (UTC), inace se vrijeme u
        // timestamptz kolonama tiho pomjera za 1-2 sata.
        $appZone = $this->configString('app.timezone');
        $dbZone = $this->configString('database.connections.'.$this->configString('database.default').'.timezone');
        $this->assert(
            'APP_TIMEZONE je UTC i DB_TIMEZONE ista (ADR T-0006)',
            $appZone === 'UTC' && ($dbZone === '' || $dbZone === $appZone),
            "app: {$appZone}, baza: ".($dbZone === '' ? 'nije postavljena' : $dbZone),
        );

        // Queue je TVRD uslov, za razliku od kesa i sesija: `config/horizon.php` je vezan na
        // `connection => 'redis'`, a worker kontejner pokrece `php artisan horizon`. Sa bilo kojim
        // drugim driverom poslovi uredno padnu u red (npr. `jobs` tabelu) i tamo ostanu zauvijek —
        // Horizon ih nikad ne pokupi. Kvar je TIH: nista ne puca, podsjetnici se prosto ne salju.
        $queue = $this->configString('queue.default');
        $this->assert(
            'QUEUE_CONNECTION je redis (Horizon slusa samo redis)',
            $queue === 'redis',
            $queue !== '' ? "trenutno: {$queue}" : null,
        );

        // Kes i sesije su UPOZORENJE, ne blocker. Migracija 0001_01_01_000022 je dodala `cache`,
        // `cache_locks` i `sessions` tabele, pa `database` driver stvarno radi — samo je sporiji i
        // pravi dodatan promet ka bazi. Ranije te tabele nisu postojale i `database` je znacio
        // HTTP 500 na prvom zahtjevu; sada je legitimna alternativa.
        $cache = $this->configString('cache.default');
        $this->suggest(
            'CACHE_STORE je redis',
            $cache === 'redis',
            $cache !== '' ? "trenutno: {$cache} — radi, ali sporije od redisa" : null,
        );

        $session = $this->configString('session.driver');
        $this->suggest(
            'SESSION_DRIVER je redis',
            $session === 'redis',
            $session !== '' ? "trenutno: {$session} — radi, ali sporije od redisa" : null,
        );
    }

    private function checkDatabaseRole(): void
    {
        $this->components->info('Aplikaciona DB rola (DEPLOYMENT.md § Jedna aplikaciona rola)');

        try {
            /** @var object{rolsuper: bool, rolbypassrls: bool, current_user: string}|null $role */
            $role = DB::selectOne('SELECT current_user, rolsuper, rolbypassrls FROM pg_roles WHERE rolname = current_user');
        } catch (Throwable $failure) {
            $this->assert('konekcija na bazu radi', false, $failure->getMessage());

            return;
        }

        if ($role === null) {
            $this->assert('rola je vidljiva u pg_roles', false);

            return;
        }

        // Aplikacija radi kao JEDNA rola koja je ujedno vlasnik tabela i pokrece migracije
        // (DEPLOYMENT.md § Jedna aplikaciona rola). Zato ove dvije provjere nose sve: RLS na
        // vlasnika vazi zbog FORCE ROW LEVEL SECURITY, ali superuser i BYPASSRLS role zaobilaze
        // i politike i FORCE. Ako je iko ikad podesio DB_USERNAME na Coolify-jev DB korisnik
        // (koji JESTE superuser te instance), svih 13 politika ostaje uredno kreirano a tenant
        // izolacije nema — i to se ne vidi nigdje osim ovdje.
        $this->assert("aplikaciona rola ({$role->current_user}) NIJE superuser", $role->rolsuper === false);
        $this->assert("aplikaciona rola ({$role->current_user}) NEMA BYPASSRLS", $role->rolbypassrls === false);
    }

    /**
     * Ziv dokaz da je izolacija fail-closed, ne samo da su politike prisutne.
     *
     * Cita zasticenu tabelu BEZ postavljenog `termini.organization_id`. Ako se vrati bilo koji
     * red, RLS ne vazi za rolu pod kojom aplikacija stvarno radi — bez obzira sto metapodaci
     * kazu da su politike na mjestu.
     */
    private function checkRlsIsFailClosed(): void
    {
        $this->components->info('RLS fail-closed provjera (Ustav §3)');

        try {
            // RESET (ne SET na prazan string) da provjera ne zavisi od stanja prethodne sesije;
            // politika koristi NULLIF(..., '') pa su oba slucaja fail-closed, ali RESET je ono
            // sto stvarno oponasa svjezu konekciju bez tenant konteksta.
            DB::statement('RESET termini.organization_id');

            /** @var object{count: int}|null $result */
            $result = DB::selectOne('SELECT count(*) AS count FROM organization_patient_records');

            $this->assert(
                'citanje bez organization_id vraca 0 redova',
                $result !== null && (int) $result->count === 0,
                $result !== null ? "vraceno {$result->count}" : null,
            );
        } catch (Throwable $failure) {
            $this->assert('citanje bez organization_id vraca 0 redova', false, $failure->getMessage());
        }
    }

    private function checkRowLevelSecurity(): void
    {
        $this->components->info('Row Level Security');

        try {
            /** @var list<object{relname: string, relrowsecurity: bool, relforcerowsecurity: bool, policies: int}> $rows */
            $rows = DB::select('
                SELECT c.relname,
                       c.relrowsecurity,
                       c.relforcerowsecurity,
                       (SELECT count(*) FROM pg_policy p WHERE p.polrelid = c.oid) AS policies
                FROM pg_class c
                JOIN pg_namespace n ON n.oid = c.relnamespace
                WHERE n.nspname = current_schema() AND c.relname = ANY(?)
            ', ['{'.implode(',', self::RLS_TABLES).'}']);
        } catch (Throwable $failure) {
            $this->assert('RLS metapodaci su citljivi', false, $failure->getMessage());

            return;
        }

        $byTable = [];
        foreach ($rows as $row) {
            $byTable[$row->relname] = $row;
        }

        foreach (self::RLS_TABLES as $table) {
            $row = $byTable[$table] ?? null;

            $this->assert(
                "{$table}: RLS ENABLE + FORCE + politika",
                $row !== null && $row->relrowsecurity && $row->relforcerowsecurity && (int) $row->policies > 0,
                $row === null ? 'tabela ne postoji (migracije nisu pokrenute?)' : null,
            );
        }

        // Od migracije 000307 nema tabela bez RLS; lista ostaje za buduce izuzetke (svaki uz razlog u docs/product/RLS-COVERAGE.md).
        $this->components->info('Tabele sa organization_id bez RLS (SCOPE_ONLY_TABLES): '.count(self::SCOPE_ONLY_TABLES));
    }

    /**
     * Privatnost (port iz dental-saas): zakazani poslovi za brisanje naloga, retention i ponovni termin moraju postojati
     * u rasporedu; politika TOTP-a za vlasnika i retention `--apply` su odluke, pa samo upozoravaju.
     */
    private function checkPrivacyJobs(): void
    {
        $this->components->info('Privatnost i zakazani poslovi');

        $commands = collect(app(Schedule::class)->events())->map(fn ($event): string => (string) $event->command);

        foreach (['accounts:process-deletions', 'documents:retention-review', 'clients:recall-invites'] as $command) {
            $this->assert("{$command} je u rasporedu", $commands->contains(fn (string $c): bool => str_contains($c, $command)));
        }

        if (config('auth.owner_totp_required') !== true) {
            $this->components->warn('STAFF_OWNER_TOTP_REQUIRED nije ukljucen: TOTP za vlasnika je preporuka, ne obaveza (odluka vlasnika proizvoda, T-0002).');
        }

        if (config('retention.apply') !== true) {
            $this->components->warn('RETENTION_APPLY=false: retention prolaz samo broji (dry-run). Rokovi cuvanja nisu potvrdjeni.');
        }
    }

    private function checkAuditPartitions(): void
    {
        $this->components->info('access_audit_logs particije (Ustav §4)');

        $start = CarbonImmutable::now()->startOfMonth();

        // Tekuci I sljedeci mjesec — particija koja fali znaci da red upada u default particiju,
        // odakle se kasnije ne moze premjestiti bez rucnog detacha (vidi EnsureAuditLogPartitions).
        foreach ([0, 1] as $offset) {
            $partition = 'access_audit_logs_'.$start->addMonths($offset)->format('Y_m');

            try {
                /** @var object{exists: bool}|null $result */
                $result = DB::selectOne('SELECT to_regclass(?) IS NOT NULL AS exists', [$partition]);
                $this->assert("particija {$partition} postoji", $result !== null && $result->exists === true);
            } catch (Throwable $failure) {
                $this->assert("particija {$partition} postoji", false, $failure->getMessage());
            }
        }
    }

    private function checkRedis(): void
    {
        $this->components->info('Redis');

        try {
            Redis::connection()->command('ping', []);
            $this->assert('Redis odgovara na PING', true);
        } catch (Throwable $failure) {
            // Bez Redisa nema ni sesija ni queue-a — Horizon se ne podize, podsjetnici stoje.
            $this->assert('Redis odgovara na PING', false, $failure->getMessage());
        }
    }

    /**
     * `config()` vraca mixed; cijela komanda poredi konfiguraciju sa ocekivanim vrijednostima, pa
     * je jedno mjesto za "procitaj kao string, inace prazno" citljivije od kastova na svakom pozivu.
     */
    private function configString(string $key): string
    {
        $value = config($key);

        return is_string($value) ? $value : '';
    }

    /**
     * Preporuka, ne uslov: ispisuje WARN i NE utice na izlazni kod.
     *
     * Razlika prema `assert` je namjerna i vazna — gate koji obara release zbog stvari koja radi
     * (samo sporije) natjera ljude da ga zaobilaze, pa prestane hvatati i ono zbog cega postoji.
     */
    private function suggest(string $label, bool $passed, ?string $detail = null): void
    {
        if ($passed) {
            $this->components->twoColumnDetail($label, '<fg=green>OK</>');

            return;
        }

        $this->components->twoColumnDetail($label.($detail !== null ? " ({$detail})" : ''), '<fg=yellow>WARN</>');
    }

    private function assert(string $label, bool $passed, ?string $detail = null): void
    {
        if ($passed) {
            $this->components->twoColumnDetail($label, '<fg=green>OK</>');

            return;
        }

        $this->failures++;
        $this->components->twoColumnDetail($label.($detail !== null ? " ({$detail})" : ''), '<fg=red>FAIL</>');
    }
}
