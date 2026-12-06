<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use Illuminate\Support\Facades\DB;

/**
 * Postavlja PostgreSQL sesijsku promjenljivu `dentalhub.organization_id` koju RLS politike
 * citaju (migracija 0001_01_01_000013, db/schema.sql sekcija 13):
 *
 *   current_setting('dentalhub.organization_id', true)::uuid
 *
 * Koristimo `SELECT set_config(name, value, is_local)` umjesto doslovnog
 * `SET LOCAL "dentalhub.organization_id" = ?` jer PostgreSQL SET naredba ne prihvata bind
 * parametre — set_config sa is_local=true je funkcionalno identican SET LOCAL (vazi samo do
 * kraja tekuce transakcije) uz bezbjedno parametrizovano prosljedjivanje vrijednosti.
 *
 * Kontrakt: mora se pozvati na pocetku SVAKE tenant transakcije (HTTP middleware, queue job).
 * Van transakcije "LOCAL" semantika ne postoji pa vrijednost vazi do kraja konekcije/sesije —
 * pozivalac je odgovoran da ovo izvrsi unutar DB::transaction() bloka kad je to bitno.
 */
final class SetsPostgresTenantVariable
{
    public function __construct(private readonly string $connection = 'pgsql') {}

    public function set(string $organizationId): void
    {
        DB::connection($this->connection)->statement(
            'SELECT set_config(?, ?, true)',
            ['dentalhub.organization_id', $organizationId],
        );
    }
}
