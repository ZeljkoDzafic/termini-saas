<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Izvrsava callback u kontekstu jednog biznisa (aplikacioni TenantContext + PostgreSQL `termini.organization_id`) za
 * servise koji se zovu bez HTTP tenant middleware-a (javni profil, queue, zatvaranja). Pod produkcijskom DB ulogom
 * RLS bez ovog konteksta vraca 0 redova. Prethodna vrijednost varijable se vraca na izlasku, pa poziv unutar tudjeg
 * konteksta ne curi.
 */
final class RunsInTenant
{
    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public static function run(string $organizationId, Closure $callback): mixed
    {
        return DB::transaction(static function () use ($organizationId, $callback): mixed {
            $previous = DB::selectOne("SELECT current_setting('termini.organization_id', true) AS v");
            $previousValue = is_object($previous) && is_string($previous->v ?? null) ? $previous->v : '';

            (new SetsPostgresTenantVariable)->set($organizationId);

            try {
                return app(TenantContext::class)->runFor($organizationId, static fn (): mixed => $callback());
            } finally {
                (new SetsPostgresTenantVariable)->set($previousValue);
            }
        });
    }
}
