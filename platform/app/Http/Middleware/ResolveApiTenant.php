<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Identity\CurrentUserContext;
use App\Support\Tenancy\CrossTenantAccess;
use App\Models\OrganizationMembership;
use App\Models\User;
use App\Support\Tenancy\SetsPostgresTenantVariable;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tenant kontekst za API osoblja (ADR-0018).
 *
 * ZASTO ODVOJEN OD `ResolveTenant`: web verzija cita aktivnu organizaciju iz SESIJE (postavlja je
 * `SelectActiveOrganizationOnLogin` pri prijavi). API nema sesiju, a stomatolog radi u VISE
 * ordinacija — pa organizacija mora doci EKSPLICITNO uz svaki zahtjev (`organization_id`).
 * Preuzimanje "zadnje koristene" ili "prve po redu" bi znacilo da klijent nikad nije siguran ciji
 * karton gleda; kod kliničkih podataka to nije prihvatljivo.
 *
 * FAIL-CLOSED I UNIFORMAN ODGOVOR: nedostajuca, nepostojeca ILI tudja organizacija daju istu
 * 404. Razlika izmedju 403 ("postoji ali nemas pristup") i 404 ("ne postoji") bi bila
 * enumeracija ordinacija — napadac sa validnim tokenom bi mogao mapirati koje organizacije
 * postoje na platformi.
 *
 * OVO NIJE AUTORIZACIJA, NEGO KONTEKST. Middleware samo dokazuje da korisnik ima AKTIVNO clanstvo
 * i postavlja `TenantContext`. Sta smije uraditi u toj organizaciji i dalje odlucuje
 * `AccessEvaluator` kroz policy klase — API nema vlastitu autorizacionu granu (ADR-0018).
 */
final class ResolveApiTenant
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        abort_unless($user instanceof User, 401);

        $organizationId = $request->query('organization_id') ?? $request->input('organization_id');

        abort_unless(is_string($organizationId) && trim($organizationId) !== '', 404);

        abort_unless($this->hasActiveMembership($user, trim($organizationId)), 404);

        $organizationId = trim($organizationId);
        $context = app(TenantContext::class);
        $currentUser = app(CurrentUserContext::class);

        // Isto kao ResolveTenant (web): RLS varijabla se postavlja UNUTAR transakcije, inace je
        // baza sa FORCE ROW LEVEL SECURITY ne vidi i API vraca prazne liste (ili, gore, upis
        // pada na WITH CHECK). Kontekst se cisti bez obzira na ishod.
        try {
            /** @var Response $response */
            $response = DB::transaction(function () use ($context, $currentUser, $organizationId, $user, $next, $request): Response {
                $context->set($organizationId);
                $currentUser->set($user->id);
                app(SetsPostgresTenantVariable::class)->set($organizationId);

                /** @var Response $inner */
                $inner = $next($request);

                return $inner;
            });

            return $response;
        } finally {
            $context->forget();
            $currentUser->forget();
        }
    }

    /**
     * Aktivno clanstvo: `active_from` je proslo i `active_until` je NULL ili jos nije proslo.
     * Ista definicija kao `User::hasActiveOrganizationMembership()` koju Filament panel koristi —
     * namjerno se ne razilazi, inace bi API i web imali razlicit pojam "radi ovdje".
     */
    private function hasActiveMembership(User $user, string $organizationId): bool
    {
        $today = CarbonImmutable::now()->toDateString();

        // Clanstvo se cita prije konteksta biznisa: RLS `user_own_read` (termini.user_id) dopusta samo vlastita clanstva.
        return CrossTenantAccess::forUser($user->id, static fn (): bool => OrganizationMembership::query()
            ->where('user_id', $user->id)
            ->where('organization_id', $organizationId)
            ->where('active_from', '<=', $today)
            ->where(function ($query) use ($today): void {
                $query->whereNull('active_until')->orWhere('active_until', '>=', $today);
            })
            ->exists());
    }
}
