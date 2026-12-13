<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Marketing;

use App\Models\MarketingConsent;
use App\Models\Organization;
use App\Models\PatientIdentity;
use App\Models\PracticeRelationship;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use App\Support\Tenancy\CrossTenantAccess;
use App\Support\Tenancy\SetsPostgresTenantVariable;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Klijent sam daje i opoziva marketinski pristanak prema biznisu (klijentski portal). Cross-tenant, pa ide
 * kroz `CrossTenantAccess::forPatient` i politike `patient_own_*` (migracija 000090): klijent cita/upisuje/mijenja
 * SAMO svoje redove i samo kod biznisa sa kojim ima aktivan odnos; baza to provjerava, ne samo ovaj servis.
 * Tekst pristanka NIJE pravno potvrdjen (advokat). Izvedena zastavica `marketing_opt_in` se usklađuje poslije,
 * u kontekstu biznisa (klijentu nije dat upis u zapis klijenta).
 */
final class PatientMarketingConsentService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly TenantContext $tenant,
        private readonly SetsPostgresTenantVariable $variable,
        private readonly MarketingConsentService $consents,
    ) {}

    /**
     * Biznisi sa kojima klijent ima aktivan odnos i stanje pristanka po namjeni.
     *
     * @return list<array{organization: Organization, consents: array<string, MarketingConsent|null>}>
     */
    public function overview(PatientIdentity $patient): array
    {
        $organizations = Organization::query()->whereIn('id', $this->organizationIds($patient))->orderBy('public_name')->get();

        /** @var list<MarketingConsent> $active */
        $active = CrossTenantAccess::forPatient($patient->id, static fn (): array => array_values(MarketingConsent::withoutTenantScope()
            ->active()
            ->where('patient_identity_id', $patient->id)
            ->get()
            ->all()));

        $out = [];

        foreach ($organizations as $organization) {
            $perPurpose = [];

            foreach (array_keys(MarketingConsentService::NOTICE_VERSIONS) as $purpose) {
                $perPurpose[$purpose] = null;

                foreach ($active as $consent) {
                    if ($consent->organization_id === $organization->id && $consent->purpose === $purpose) {
                        $perPurpose[$purpose] = $consent;
                    }
                }
            }

            $out[] = ['organization' => $organization, 'consents' => $perPurpose];
        }

        return $out;
    }

    /**
     * @return bool true ako je pristanak upisan; false ako je vec postojao ili klijent nema odnos sa biznisom
     */
    public function grant(PatientIdentity $patient, string $organizationId, string $purpose): bool
    {
        $this->assertPurpose($purpose);

        if (! in_array($organizationId, $this->organizationIds($patient), true)) {
            return false;
        }

        $created = CrossTenantAccess::forPatient($patient->id, function () use ($patient, $organizationId, $purpose): ?MarketingConsent {
            $exists = MarketingConsent::withoutTenantScope()
                ->active()
                ->where('organization_id', $organizationId)
                ->where('patient_identity_id', $patient->id)
                ->where('purpose', $purpose)
                ->exists();

            if ($exists) {
                return null;
            }

            return MarketingConsent::withoutTenantScope()->create([
                'organization_id' => $organizationId,
                'patient_identity_id' => $patient->id,
                'purpose' => $purpose,
                'source' => MarketingConsent::SOURCE_PORTAL,
                'notice_version' => MarketingConsentService::NOTICE_VERSIONS[$purpose],
                'recorded_by_user_id' => $patient->user_id,
                'granted_at' => CarbonImmutable::now(),
            ]);
        });

        if (! $created instanceof MarketingConsent) {
            return false;
        }

        $this->record('marketing_consent.grant', $created, $patient, ['source' => MarketingConsent::SOURCE_PORTAL]);
        $this->syncFlag($organizationId, $patient->id);

        return true;
    }

    public function revoke(PatientIdentity $patient, string $organizationId, string $purpose): bool
    {
        $this->assertPurpose($purpose);

        /** @var MarketingConsent|null $revoked */
        $revoked = CrossTenantAccess::forPatient($patient->id, function () use ($patient, $organizationId, $purpose): ?MarketingConsent {
            $consent = MarketingConsent::withoutTenantScope()
                ->active()
                ->where('organization_id', $organizationId)
                ->where('patient_identity_id', $patient->id)
                ->where('purpose', $purpose)
                ->first();

            if (! $consent instanceof MarketingConsent) {
                return null;
            }

            $consent->forceFill(['revoked_at' => CarbonImmutable::now(), 'revoked_by_user_id' => $patient->user_id])->save();

            return $consent;
        });

        if (! $revoked instanceof MarketingConsent) {
            return false;
        }

        $this->record('marketing_consent.revoke', $revoked, $patient, ['via' => 'patient_portal']);
        $this->syncFlag($organizationId, $patient->id);

        return true;
    }

    /**
     * @return list<string>
     */
    private function organizationIds(PatientIdentity $patient): array
    {
        $ids = [];

        $related = CrossTenantAccess::forPatient($patient->id, static fn () => PracticeRelationship::withoutTenantScope()->where('patient_identity_id', $patient->id)->where('status', 'active')->pluck('organization_id'));

        foreach ($related as $id) {
            if (is_string($id)) {
                $ids[$id] = $id;
            }
        }

        return array_values($ids);
    }

    private function assertPurpose(string $purpose): void
    {
        if (! array_key_exists($purpose, MarketingConsentService::NOTICE_VERSIONS)) {
            throw new InvalidArgumentException("Nepoznata namjena pristanka: {$purpose}");
        }
    }

    private function syncFlag(string $organizationId, string $patientIdentityId): void
    {
        DB::transaction(function () use ($organizationId, $patientIdentityId): void {
            $this->variable->set($organizationId);
            $this->tenant->runFor($organizationId, fn () => $this->consents->syncFlag($patientIdentityId));
        });
    }

    /**
     * @param  array<string, string>  $context
     */
    private function record(string $action, MarketingConsent $consent, PatientIdentity $patient, array $context): void
    {
        $this->audit->record(new AuditEvent(
            action: $action,
            resourceType: 'marketing_consents',
            resourceId: $consent->id,
            patientIdentityId: $consent->patient_identity_id,
            purpose: 'patient_self_service',
            consentGrantId: null,
            result: 'success',
            context: ['purpose' => $consent->purpose, 'notice_version' => $consent->notice_version] + $context,
            actorUserId: $patient->user_id,
            actingOrganizationId: $consent->organization_id,
        ));
        $this->audit->flush();
    }
}
