<?php

declare(strict_types=1);

namespace App\Domain\Tenancy;

use App\Models\Location;
use App\Support\Tenancy\CrossTenantAccess;
use Illuminate\Http\Request;

/**
 * Rezolvuje aktivnu organizaciju iz requesta za ResolveTenant middleware (tasks.md T004), po
 * prioritetu: eksplicitni route parametar → header → subdomena → sesija.
 */
final class TenantResolver
{
    public function resolve(Request $request): ?string
    {
        $fromRoute = $request->route('organizationId');

        if (is_string($fromRoute) && $fromRoute !== '') {
            return $fromRoute;
        }

        $fromHeader = $request->header('X-Organization-Id');

        if (is_string($fromHeader) && $fromHeader !== '') {
            return $fromHeader;
        }

        $fromSubdomain = $this->resolveFromSubdomain($request);

        if ($fromSubdomain !== null) {
            return $fromSubdomain;
        }

        if ($request->hasSession()) {
            $fromSession = $request->session()->get('active_organization_id');

            if (is_string($fromSession) && $fromSession !== '') {
                return $fromSession;
            }
        }

        return null;
    }

    /**
     * Organizacije (db/schema.sql sekcija 02) nemaju svoj slug — jedino locations.public_slug
     * postoji (sekcija 02, "public_slug citext UNIQUE"). Dok platforma nema slug na nivou
     * organizacije, subdomena se mapira preko prve lokacije čiji public_slug odgovara; ako
     * ordinacija dobije zaseban slug u budućnosti, ovo mjesto je jedino koje treba promijeniti.
     */
    private function resolveFromSubdomain(Request $request): ?string
    {
        $host = $request->getHost();
        $parts = explode('.', $host);

        if (count($parts) < 3) {
            return null;
        }

        $subdomain = $parts[0];

        if ($subdomain === '' || $subdomain === 'www') {
            return null;
        }

        // Rjesavanje biznisa iz poddomene je prije svakog tenant konteksta (i za neobjavljene lokacije), pa ide u sistemskom kontekstu (RLS na `locations`).
        $organizationId = CrossTenantAccess::asPlatformAdmin(static fn (): mixed => Location::withoutTenantScope()
            ->where('public_slug', $subdomain)
            ->value('organization_id'));

        return is_string($organizationId) ? $organizationId : null;
    }
}
