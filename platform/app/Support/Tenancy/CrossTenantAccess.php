<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Namjerne cross-tenant rute kroz RLS (migracija 0001_01_01_000070). Umjesto da kod zaobilazi
 * izolaciju sa `withoutTenantScope()` pa se oslanja na superuser DB ulogu, ovdje se postavlja uska,
 * transakcijska sesijska promjenljiva koju citaju samo posebne politike na `reviews` i
 * `waitlist_entries`:
 *
 * - `termini.platform_admin`: platform panel (moderacija); poziva se samo za is_platform_admin.
 * - `termini.patient_identity_id`: klijentski portal; vidi samo redove tog klijenta.
 * - `termini.user_id`: prijava i provjera clanstva; korisnik vidi samo VLASTITA clanstva (`organization_memberships.user_own_read`).
 *
 * Promjenljive vrijede do kraja transakcije (`set_config(..., true)`), pa se pozivalac uvijek
 * izvrsava unutar DB::transaction() (ugnijezdeni poziv je savepoint, set_config ostaje).
 */
final class CrossTenantAccess
{
    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public static function asPlatformAdmin(Closure $callback): mixed
    {
        return DB::transaction(static function () use ($callback): mixed {
            $previous = DB::selectOne("SELECT current_setting('termini.platform_admin', true) AS v");
            $previousValue = is_object($previous) && is_string($previous->v ?? null) ? $previous->v : '';
            DB::statement('SELECT set_config(?, ?, true)', ['termini.platform_admin', 'on']);

            try {
                return $callback();
            } finally {
                // Unutar vece transakcije bi `on` inace ostao do njenog kraja; vraca se prethodna vrijednost.
                DB::statement('SELECT set_config(?, ?, true)', ['termini.platform_admin', $previousValue]);
            }
        });
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public static function forPatient(string $patientIdentityId, Closure $callback): mixed
    {
        return DB::transaction(static function () use ($patientIdentityId, $callback): mixed {
            DB::statement('SELECT set_config(?, ?, true)', ['termini.patient_identity_id', $patientIdentityId]);

            return $callback();
        });
    }

    /**
     * Citanje vlastitih clanstava korisnika PRIJE konteksta biznisa (prijava, izbor biznisa, provjera clanstva u middleware-u). Postavlja samo
     * `termini.user_id` (politika `user_own_read` je SELECT-only) i vraca prethodnu vrijednost na izlasku.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public static function forUser(string $userId, Closure $callback): mixed
    {
        return DB::transaction(static function () use ($userId, $callback): mixed {
            $previous = DB::selectOne("SELECT current_setting('termini.user_id', true) AS v");
            $previousValue = is_object($previous) && is_string($previous->v ?? null) ? $previous->v : '';
            DB::statement('SELECT set_config(?, ?, true)', ['termini.user_id', $userId]);

            try {
                return $callback();
            } finally {
                DB::statement('SELECT set_config(?, ?, true)', ['termini.user_id', $previousValue]);
            }
        });
    }
}
