<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Identity\CurrentUserContext;
use App\Domain\Identity\CurrentUserResolver;
use App\Domain\Tenancy\TenantMembershipChecker;
use App\Domain\Tenancy\TenantResolver;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use App\Support\Tenancy\SetsPostgresTenantVariable;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ustav §3: svaki zahtjev mora imati aktivan tenant kontekst PRIJE bilo kog upita nad
 * tenant-owned podacima. Ovaj middleware (alias "tenant", registrovan u bootstrap/app.php):
 *
 *   1. rezolvuje aktivnu organizaciju (TenantResolver: ruta → header → subdomena → sesija);
 *   2. provjerava da autentikovani korisnik ima AKTIVNO članstvo u toj organizaciji
 *      (TenantMembershipChecker) — ako nema, 403 i audit red sa result='denied';
 *   3. postavlja TenantContext (aplikacioni sloj, ergonomija upita) I PostgreSQL sesijsku
 *      promjenljivu koju RLS politike čitaju (SetsPostgresTenantVariable) — stvarna linija
 *      odbrane, ADR-0007.
 *
 * === Odluka: SET LOCAL zahtijeva transakciju ===
 * SetsPostgresTenantVariable (app/Support/Tenancy — van dosega ovog taska, ne smije se mijenjati)
 * koristi `set_config(..., is_local: true)`, funkcionalni ekvivalent `SET LOCAL`: vrijednost važi
 * ISKLJUČIVO do kraja tekuće PostgreSQL transakcije. Van eksplicitne transakcije "LOCAL" nema
 * značenja pa bi vrijednost ostala do kraja KONEKCIJE — a konekcije se recikliraju (perzistentni
 * worker/PgBouncer), pa bi naredni zahtjev na istoj konekciji mogao naslijediti TUĐI
 * organization_id ako se ne postavi iznova, ili gori — jedan zaboravljen "reset" bio bi dovoljan
 * za cross-tenant curenje.
 *
 * Rješenje: cijeli ostatak zahtjeva (sve rute/kontroleri iza ovog middleware-a) se omotava u
 * DB::transaction(). Time je `dentalhub.organization_id` garantovano vidljiv SVIM upitima unutar
 * zahtjeva bez obzira na njihov broj, a pisanja se commituju atomarno na kraju zahtjeva ili
 * potpuno poništavaju ako zahtjev baci izuzetak (npr. policy odbije akciju usred obrade).
 * Alternativa (`set_config(..., false)` — sesijski) je odbačena jer bi zahtijevala disciplinovano
 * ručno čišćenje na SVAKOM izlazu iz requesta (early return, izuzetak, middleware koji ne pozove
 * $next) da se spriječi curenje konteksta na sljedeći zahtjev reciklirane konekcije; PostgreSQL
 * transakcija to garantuje sama po sebi jer čisti SVE sesijske LOCAL promjenljive na COMMIT/ROLLBACK.
 *
 * Dokaz da vrijednost stvarno važi u trenutku upita:
 * tests/Feature/Authorization/TenantIsolationTest::test_tenant_variable_is_visible_inside_wrapped_transaction
 */
final class ResolveTenant
{
    public function __construct(
        private readonly TenantResolver $tenantResolver,
        private readonly TenantMembershipChecker $membershipChecker,
        private readonly CurrentUserResolver $currentUserResolver,
        private readonly TenantContext $tenantContext,
        private readonly CurrentUserContext $currentUserContext,
        private readonly SetsPostgresTenantVariable $tenantVariable,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $organizationId = $this->tenantResolver->resolve($request);
        $user = $this->currentUserResolver->resolve($request);

        if ($organizationId === null || $user === null || ! $this->membershipChecker->hasActiveMembership($user, $organizationId)) {
            // SECURITY-PRIVACY.md § "Audit događaji" / Ustav §3: neuspješan pokušaj pristupa
            // tuđem (ili neodređenom) tenantu se auditira kao neuspjeh, ne samo tiho odbija.
            $this->auditLogger->record(new AuditEvent(
                action: 'tenant.access_denied',
                resourceType: 'organization',
                resourceId: $organizationId,
                patientIdentityId: null,
                purpose: null,
                consentGrantId: null,
                result: 'denied',
                context: ['reason' => $this->denialReason($organizationId, $user)],
                actorUserId: $user?->id,
                actingOrganizationId: $organizationId,
            ));

            abort(403, 'Nemate aktivno članstvo u ovoj organizaciji.');
        }

        try {
            return DB::transaction(function () use ($organizationId, $user, $next, $request): Response {
                $this->tenantContext->set($organizationId);
                $this->currentUserContext->set($user->id);
                $this->tenantVariable->set($organizationId);

                return $next($request);
            });
        } finally {
            // Ustav §3: kontekst se čisti na kraju zahtjeva bez obzira na ishod (uspjeh,
            // kontrolisan abort ili izuzetak) — konekcija se može reciklirati za sljedeći zahtjev.
            $this->tenantContext->forget();
            $this->currentUserContext->forget();
        }
    }

    private function denialReason(?string $organizationId, mixed $user): string
    {
        if ($organizationId === null) {
            return 'no_organization_resolved';
        }

        return $user === null ? 'unauthenticated' : 'no_active_membership';
    }
}
