<?php

declare(strict_types=1);

namespace Tests\Feature\Production;

use Illuminate\Support\Facades\DB;
use PDO;
use PDOException;
use Tests\TestCase;

/**
 * Simulira CI job `database`: db/schema.sql se primjenjuje na ČISTU bazu (redoslijed FK-ova mora
 * biti ispravan) i njena struktura se poredi sa bazom izgrađenom iz migracija (iste provjere kao
 * u .github/workflows/ci.yml: tabele, kolone, ograničenja, indeksi bez imena, RLS politike).
 *
 * Preskače se kad DB korisnik ne smije kreirati bazu (CI `tests` job i lokalni Docker ga imaju).
 */
final class SchemaDriftTest extends TestCase
{
    private ?PDO $admin = null;

    private string $scratch = '';

    protected function tearDown(): void
    {
        if ($this->admin instanceof PDO && $this->scratch !== '') {
            $this->admin->exec('DROP DATABASE IF EXISTS '.$this->scratch.' WITH (FORCE)');
        }

        parent::tearDown();
    }

    public function test_schema_sql_applies_to_a_clean_database_and_matches_migrations(): void
    {
        $this->scratch = 'tcls_drift_'.bin2hex(random_bytes(4));
        $this->admin = $this->connect(null);

        try {
            $this->admin->exec('CREATE DATABASE '.$this->scratch);
        } catch (PDOException) {
            $this->scratch = '';
            $this->markTestSkipped('DB korisnik ne smije kreirati bazu.');
        }

        $reference = $this->connect($this->scratch);
        $sql = file_get_contents(base_path('db/schema.sql'));
        $this->assertIsString($sql);

        // ON_ERROR_STOP ekvivalent: PDO baca izuzetak na prvu grešku (npr. relation ... does not exist).
        $reference->exec($sql);

        $migrated = DB::connection()->getPdo();

        foreach ($this->queries() as $label => [$query, $normalize]) {
            $a = $this->rows($reference, $query, $normalize);
            $b = $this->rows($migrated, $query, $normalize);

            $this->assertSame(
                [],
                array_values(array_diff($a, $b)),
                "Drift ({$label}): postoji u db/schema.sql, ne u migracijama.",
            );
            $this->assertSame(
                [],
                array_values(array_diff($b, $a)),
                "Drift ({$label}): postoji u migracijama, ne u db/schema.sql.",
            );
        }
    }

    /**
     * @return array<string, array{0: string, 1: bool}>
     */
    private function queries(): array
    {
        return [
            'tables' => ["SELECT tablename FROM pg_tables WHERE schemaname = 'public' AND tablename != 'migrations'", false],
            'columns' => ["SELECT table_name || '|' || column_name || '|' || udt_name || '|' || COALESCE(character_maximum_length::text, '') || '|' || COALESCE(numeric_precision::text, '') || '|' || COALESCE(numeric_scale::text, '') || '|' || is_nullable FROM information_schema.columns WHERE table_schema = 'public' AND table_name != 'migrations'", false],
            'constraints' => ["SELECT conrelid::regclass::text || '|' || contype::text || '|' || pg_get_constraintdef(oid) FROM pg_constraint WHERE connamespace = 'public'::regnamespace AND conrelid::regclass::text != 'migrations'", false],
            'indexes' => ["SELECT tablename || '|' || indexdef FROM pg_indexes WHERE schemaname = 'public' AND tablename != 'migrations'", true],
            'rls_policies' => ["SELECT tablename || '|' || policyname || '|' || cmd || '|' || COALESCE(qual, '') || '|' || COALESCE(with_check, '') FROM pg_policies WHERE schemaname = 'public'", false],
        ];
    }

    /**
     * @return list<string>
     */
    private function rows(PDO $pdo, string $query, bool $normalizeIndexNames): array
    {
        $stmt = $pdo->query($query);
        $this->assertNotFalse($stmt);
        /** @var list<string> $values */
        $values = $stmt->fetchAll(PDO::FETCH_COLUMN);

        if ($normalizeIndexNames) {
            $values = array_map(static fn (string $v): string => (string) preg_replace('/CREATE( UNIQUE)? INDEX [a-zA-Z0-9_]+ ON/', 'CREATE$1 INDEX NORMALIZED ON', $v), $values);
        }

        sort($values);

        return $values;
    }

    private function connect(?string $database): PDO
    {
        $name = config('database.default');
        $this->assertIsString($name);
        /** @var array{host: string, port: string|int, username: string, password: string} $c */
        $c = config('database.connections.'.$name);
        $dsn = sprintf('pgsql:host=%s;port=%s;dbname=%s', $c['host'], (string) $c['port'], $database ?? 'postgres');

        return new PDO($dsn, $c['username'], $c['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    }
}
