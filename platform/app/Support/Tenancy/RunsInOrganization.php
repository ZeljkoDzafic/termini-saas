<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Izvrsava citanje/pisanje u kontekstu JEDNE biznisa tako da radi i pod produkcijskom DB rolom
 * (bez BYPASSRLS): postavlja RLS varijablu u transakciji i Eloquent TenantContext. `withoutTenantScope()`
 * uklanja samo Eloquent scope, ne RLS, pa se cross-tenant tokovi (javne ocjene, recenzija pacijenta)
 * moraju raditi biznis po biznis. Isti obrazac kao PatientAppointmentReader.
 */
final class RunsInOrganization
{
    public function __construct(
        private readonly TenantContext $tenant,
        private readonly SetsPostgresTenantVariable $variable,
    ) {}

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function run(string $organizationId, Closure $callback): mixed
    {
        return DB::transaction(function () use ($organizationId, $callback): mixed {
            $this->variable->set($organizationId);

            return $this->tenant->runFor($organizationId, $callback);
        });
    }
}
