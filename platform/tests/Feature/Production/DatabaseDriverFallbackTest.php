<?php

declare(strict_types=1);

namespace Tests\Feature\Production;

use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Migracija 0001_01_01_000022: `database` driver za kes, sesije i red poslova mora biti ISPRAVNA
 * ALTERNATIVA, ne tihi kvar.
 *
 * Zasto ovo zasluzuje test: preporuceni driver je redis, pa se ovaj put nikad ne prolazi u
 * svakodnevnom radu — a Laravelov VLASTITI default za `CACHE_STORE`/`SESSION_DRIVER`/
 * `QUEUE_CONNECTION` jeste `database`. Dovoljno je da neko prepise `.env` iz generickog Laravel
 * sablona i cijela aplikacija prelazi na put koji niko ne testira.
 *
 * Prije ove migracije taj put je bio potpun ispad: izmjereno na produkcijskoj slici, sa
 * `CACHE_STORE=database` javni `/up` vraca HTTP 500 pri prvom zahtjevu, healthcheck padne i
 * deploy stane na "container is unhealthy" — dok boot log pokazuje potpun uspjeh.
 */
final class DatabaseDriverFallbackTest extends TestCase
{
    use DatabaseTransactions;

    public function test_framework_tables_exist(): void
    {
        foreach (['cache', 'cache_locks', 'sessions', 'jobs', 'job_batches', 'failed_jobs'] as $table) {
            $this->assertTrue(Schema::hasTable($table), "Tabela {$table} ne postoji.");
        }
    }

    public function test_database_cache_store_reads_and_writes(): void
    {
        $store = Cache::store('database');

        $store->put('proba_kljuc', 'vrijednost', 60);

        $this->assertSame('vrijednost', $store->get('proba_kljuc'));
        $this->assertDatabaseHas('cache', ['key' => $this->prefixed('proba_kljuc')]);

        $store->forget('proba_kljuc');
        $this->assertNull($store->get('proba_kljuc'));
    }

    public function test_database_cache_lock_table_is_usable(): void
    {
        // `cache_locks` je zasebna tabela i lako se previdi — bez nje `withoutOverlapping` na
        // scheduled komandama (routes/console.php) tiho prestane stititi od preklapanja prolaza,
        // sto je tacno ono sto sprjecava duple podsjetnike pacijentu.
        $store = Cache::store('database')->getStore();

        // Tvrdnja je i dokaz i sredstvo: `Store` interfejs sam po sebi nema `lock()`, nudi ga tek
        // `LockProvider` — pa ako `database` store ikad prestane biti LockProvider,
        // `withoutOverlapping` prestane raditi, a ovo pukne prije nego se to desi u produkciji.
        $this->assertInstanceOf(LockProvider::class, $store);

        $lock = $store->lock('proba_lock', 10);

        $this->assertTrue($lock->get());
        $this->assertDatabaseHas('cache_locks', ['key' => $this->prefixed('proba_lock')]);

        $this->assertTrue($lock->release());

        // NAMJERNO se ne testira nadmetanje za lock (drugi `get()` dok prvi drzi). Laravelov
        // `database` lock driver se oslanja na INSERT koji padne pa fallback UPDATE, a PostgreSQL
        // nakon neuspjelog izraza obara CIJELU transakciju ("current transaction is aborted") —
        // pa unutar DatabaseTransactions taj put ne moze proci. To je ogranicenje Laravelovog
        // drivera u transakcionom testu, ne ove seme; u produkciji lock radi jer se ne izvrsava
        // unutar obuhvatajuce transakcije.
    }

    public function test_database_queue_accepts_and_stores_a_job(): void
    {
        Queue::connection('database')->pushRaw('{"proba":true}', 'proba_red');

        $this->assertDatabaseHas('jobs', ['queue' => 'proba_red']);
    }

    /**
     * Kljucevi u `cache`/`cache_locks` nose `cache.prefix`; `config()` vraca mixed, pa se
     * konkatenacija radi ovdje jednom umjesto kasta na svakom pozivu.
     */
    private function prefixed(string $key): string
    {
        $prefix = config('cache.prefix');

        return (is_string($prefix) ? $prefix : '').$key;
    }

    public function test_sessions_user_id_is_uuid_not_bigint(): void
    {
        // `users.id` je uuid; Laravelova stock migracija pravi `user_id` kao bigint, u koji se
        // korisnik ne bi mogao upisati. Isti razlog zbog kojeg migracija 20 koristi `uuidMorphs`.
        /** @var object{udt_name: string}|null $column */
        $column = DB::selectOne("
            SELECT udt_name FROM information_schema.columns
            WHERE table_schema = current_schema() AND table_name = 'sessions' AND column_name = 'user_id'
        ");

        $this->assertNotNull($column);
        $this->assertSame('uuid', $column->udt_name);
    }
}
