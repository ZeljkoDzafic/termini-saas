<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Defanzivna druga provjera za ordinacijske rute (alias "tenant.required", bootstrap/app.php):
 * baca 403 ako TenantContext nije postavljen. Namijenjen da se stavi IZA "tenant" (ResolveTenant)
 * u definiciji rute, kao mreža protiv greške u konfiguraciji rute (npr. neko doda rutu bez
 * "tenant" middleware-a) — Ustav §3 tretira propušten tenant kontekst kao nedozvoljeno stanje,
 * ne kao "nastavi bez filtera".
 */
final class RequireTenant
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->tenantContext->has()) {
            abort(403, 'Tenant kontekst nije postavljen za ovaj zahtjev.');
        }

        return $next($request);
    }
}
