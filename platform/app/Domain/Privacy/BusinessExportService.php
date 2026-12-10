<?php

declare(strict_types=1);

namespace App\Domain\Privacy;

use App\Domain\Clinical\Shared\EncryptedBinary;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\User;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Izvoz podataka biznisa za vlasnika (aktivno `owner_admin` clanstvo) u JSON-u: biznis, lokacije, usluge,
 * tim, klijenti (ime i kontakt koje biznis ima), termini i racuni. Radi u kontekstu aktivnog biznisa
 * (TenantContext + RLS varijabla vec postavljeni u panelu), svaki upit eksplicitno nosi `organization_id`.
 * Izvoz se auditira bez sadrzaja. Namjerno bez bilješki o klijentima, lozinki, tokena i fiskalnog payloada.
 *
 * Skalabilnost: sklapa se u memoriji; za male biznise (cilj proizvoda) je dovoljno. Za velike izvoze dodati
 * streaming/asinhroni posao. Ovo nije pravna garancija potpunosti izvoza.
 */
final class BusinessExportService
{
    public function __construct(private readonly TenantContext $tenant, private readonly AuditLogger $audit) {}

    public function isOwner(User $user, string $organizationId): bool
    {
        $today = CarbonImmutable::now()->toDateString();

        return OrganizationMembership::query()
            ->where('user_id', $user->id)
            ->where('organization_id', $organizationId)
            ->where('role', 'owner_admin')
            ->where('active_from', '<=', $today)
            ->where(fn ($q) => $q->whereNull('active_until')->orWhere('active_until', '>=', $today))
            ->exists();
    }

    /**
     * @return array<string, mixed>
     *
     * @throws \RuntimeException kad nema aktivnog biznisa ili korisnik nije vlasnik
     */
    public function export(User $user): array
    {
        $organizationId = $this->tenant->id();

        if ($organizationId === null || ! $this->isOwner($user, $organizationId)) {
            throw new \RuntimeException('Izvoz podataka biznisa je dostupan samo vlasniku aktivnog biznisa.');
        }

        $organization = Organization::query()->findOrFail($organizationId);

        $bundle = [
            'exported_at' => CarbonImmutable::now()->toIso8601String(),
            'organization' => [
                'id' => $organization->id,
                'legal_name' => $organization->legal_name,
                'public_name' => $organization->public_name,
                'country_code' => $organization->country_code,
                'status' => $organization->status,
            ],
            'locations' => $this->rows('locations', $organizationId, ['id', 'name', 'timezone', 'city', 'postal_code', 'country_code', 'active', 'public_listed']),
            'services' => $this->rows('services', $organizationId, ['id', 'name', 'category', 'duration_min', 'public']),
            'team' => $this->rows('practice_team_members', $organizationId, ['id', 'display_name', 'role', 'title', 'public']),
            'clients' => $this->clients($organizationId),
            'appointments' => $this->appointments($organizationId),
            'invoices' => $this->rows('invoices', $organizationId, ['id', 'appointment_id', 'status', 'total_amount', 'currency', 'issued_at', 'fiscal_receipt_number']),
        ];

        $this->audit->record(new AuditEvent(
            action: 'business.export',
            resourceType: 'organizations',
            resourceId: $organizationId,
            patientIdentityId: null,
            purpose: null,
            consentGrantId: null,
            result: 'success',
            context: ['clients' => count($bundle['clients']), 'appointments' => count($bundle['appointments'])],
            actorUserId: $user->id,
            actingOrganizationId: $organizationId,
        ));
        $this->audit->flush();

        return $bundle;
    }

    /**
     * @param  list<string>  $columns
     * @return list<array<string, mixed>>
     */
    private function rows(string $table, string $organizationId, array $columns): array
    {
        /** @var list<array<string, mixed>> $rows */
        $rows = array_values(array_map(
            static fn (object $row): array => (array) $row,
            DB::table($table)->where('organization_id', $organizationId)->orderBy('id')->get($columns)->all(),
        ));

        return $rows;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function clients(string $organizationId): array
    {
        $rows = DB::table('organization_patient_records as r')
            ->join('patient_identities as p', 'p.id', '=', 'r.patient_identity_id')
            ->where('r.organization_id', $organizationId)
            ->orderBy('r.id')
            ->get(['r.id', 'r.patient_identity_id', 'r.status', 'r.visit_count', 'r.last_visit_at', 'r.marketing_opt_in', 'p.legal_name_enc', 'p.contact_enc']);

        $out = [];

        foreach ($rows as $row) {
            $out[] = [
                'record_id' => $row->id,
                'client_id' => $row->patient_identity_id,
                'status' => $row->status,
                'visit_count' => $row->visit_count,
                'last_visit_at' => $row->last_visit_at,
                'marketing_opt_in' => (bool) $row->marketing_opt_in,
                'name' => EncryptedBinary::decrypt($row->legal_name_enc),
                'contact' => EncryptedBinary::decrypt($row->contact_enc),
            ];
        }

        return $out;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function appointments(string $organizationId): array
    {
        $rows = DB::table('appointments')
            ->where('organization_id', $organizationId)
            ->orderBy('created_at')
            ->get(['id', 'location_id', 'patient_identity_id', 'provider_id', 'service_id', 'status', 'source', 'created_at', DB::raw('lower(slot) as starts_at'), DB::raw('upper(slot) as ends_at')]);

        /** @var list<array<string, mixed>> $out */
        $out = array_values(array_map(static fn (object $row): array => (array) $row, $rows->all()));

        return $out;
    }
}
