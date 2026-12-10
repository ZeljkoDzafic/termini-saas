<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\Tenancy\CrossTenantAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Platform panel nema tenant kontekst (admin nije clan nijedne organizacije). Za prijavljenog
 * is_platform_admin korisnika zahtjev se omotava u transakciju sa `termini.platform_admin = on`
 * da moderacija recenzija radi i pod ne-privilegovanom DB ulogom (migracija 000070). Ostali
 * korisnici prolaze bez promjene, pa RLS ostaje fail-closed.
 */
final class PlatformAdminRlsContext
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User || ! $user->is_platform_admin) {
            return $next($request);
        }

        return CrossTenantAccess::asPlatformAdmin(static fn (): Response => $next($request));
    }
}
