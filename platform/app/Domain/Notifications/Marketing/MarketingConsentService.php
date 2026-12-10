<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Marketing;

use App\Domain\Identity\CurrentUserContext;
use App\Models\MarketingConsent;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Jedina tacka upisa marketinskog pristanka (port iz dental-saas PX-13/PX-32). Poziva se u kontekstu
 * biznisa (TenantContext + RLS varijabla), iz panela ili iz javne odjave. Davanje je idempotentno;
 * opoziv ne brise red. Nakon svake promjene se `organization_patient_records.marketing_opt_in` uskladi
 * (izvedena zastavica: postoji bar jedan aktivan pristanak) jer je koristi masovna obavijest.
 *
 * `notice_version` je verzija teksta koji klijent prihvata; mijenja se kad se tekst promijeni.
 * Tekst pristanka NIJE pravno potvrdjen (advokat).
 */
final class MarketingConsentService
{
    /** @var array<string, string> */
    public const array NOTICE_VERSIONS = [
        MarketingConsent::PURPOSE_BIRTHDAY => 'birthday-v1',
        MarketingConsent::PURPOSE_RECALL => 'recall-v1',
    ];

    public function __construct(
        private readonly TenantContext $tenant,
        private readonly CurrentUserContext $currentUser,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Pristanak za sve namjene (rodjendan + ponovni termin), npr. kad klijent u biznisu pristane na poruke.
     */
    public function grantAll(string $patientIdentityId, string $source): void
    {
        foreach (array_keys(self::NOTICE_VERSIONS) as $purpose) {
            $this->grant($patientIdentityId, $source, $purpose);
        }
    }

    public function grant(string $patientIdentityId, string $source, string $purpose = MarketingConsent::PURPOSE_BIRTHDAY): MarketingConsent
    {
        if (! in_array($source, [MarketingConsent::SOURCE_PORTAL, MarketingConsent::SOURCE_PRACTICE, MarketingConsent::SOURCE_ONLINE_BOOKING], true)) {
            throw new InvalidArgumentException("Nepoznat izvor pristanka: {$source}");
        }

        if (! array_key_exists($purpose, self::NOTICE_VERSIONS)) {
            throw new InvalidArgumentException("Nepoznata namjena pristanka: {$purpose}");
        }

        $organizationId = $this->organizationId();
        $existing = $this->active($patientIdentityId, $purpose);

        if ($existing instanceof MarketingConsent) {
            return $existing;
        }

        $consent = MarketingConsent::query()->create([
            'organization_id' => $organizationId,
            'patient_identity_id' => $patientIdentityId,
            'purpose' => $purpose,
            'source' => $source,
            'notice_version' => self::NOTICE_VERSIONS[$purpose],
            'recorded_by_user_id' => $this->currentUser->id(),
            'granted_at' => CarbonImmutable::now(),
        ]);

        $this->record('marketing_consent.grant', $consent, ['source' => $source]);
        $this->syncFlag($patientIdentityId);

        return $consent;
    }

    /**
     * Opoziv svih namjena kod ovog biznisa (jedan klik/odjava). Vraca broj opozvanih pristanaka.
     *
     * @param  string  $via  'practice' (osoblje) ili 'optout_link' (klijent iz poruke); samo za audit
     */
    public function revokeAll(string $patientIdentityId, string $via = 'practice'): int
    {
        $this->organizationId();
        $count = 0;

        foreach (MarketingConsent::query()->active()->where('patient_identity_id', $patientIdentityId)->get() as $consent) {
            $consent->forceFill([
                'revoked_at' => CarbonImmutable::now(),
                'revoked_by_user_id' => $this->currentUser->id(),
            ])->save();

            $this->record('marketing_consent.revoke', $consent, ['via' => $via]);
            $count++;
        }

        $this->syncFlag($patientIdentityId);

        return $count;
    }

    public function revoke(string $patientIdentityId, string $purpose, string $via = 'practice'): bool
    {
        $consent = $this->active($patientIdentityId, $purpose);

        if (! $consent instanceof MarketingConsent) {
            return false;
        }

        $consent->forceFill([
            'revoked_at' => CarbonImmutable::now(),
            'revoked_by_user_id' => $this->currentUser->id(),
        ])->save();

        $this->record('marketing_consent.revoke', $consent, ['via' => $via]);
        $this->syncFlag($patientIdentityId);

        return true;
    }

    public function active(string $patientIdentityId, string $purpose = MarketingConsent::PURPOSE_BIRTHDAY): ?MarketingConsent
    {
        $this->organizationId();

        return MarketingConsent::query()
            ->active()
            ->where('patient_identity_id', $patientIdentityId)
            ->where('purpose', $purpose)
            ->first();
    }

    public function has(string $patientIdentityId, string $purpose): bool
    {
        return $this->active($patientIdentityId, $purpose) instanceof MarketingConsent;
    }

    /**
     * Uskladi izvedenu zastavicu `marketing_opt_in` (poziva se u kontekstu biznisa, i kad je pristanak
     * upisao sam klijent kroz portal pod cross-tenant politikom).
     */
    public function syncFlag(string $patientIdentityId): void
    {
        $any = MarketingConsent::query()->active()->where('patient_identity_id', $patientIdentityId)->exists();

        DB::table('organization_patient_records')
            ->where('organization_id', $this->organizationId())
            ->where('patient_identity_id', $patientIdentityId)
            ->update([
                'marketing_opt_in' => $any,
                'marketing_opt_in_at' => $any ? CarbonImmutable::now() : null,
            ]);
    }

    private function organizationId(): string
    {
        $id = $this->tenant->id();

        if ($id === null) {
            throw new InvalidArgumentException('Marketinski pristanak se upisuje samo u kontekstu biznisa.');
        }

        return $id;
    }

    /**
     * @param  array<string, string>  $context
     */
    private function record(string $action, MarketingConsent $consent, array $context): void
    {
        $this->audit->record(new AuditEvent(
            action: $action,
            resourceType: 'marketing_consents',
            resourceId: $consent->id,
            patientIdentityId: $consent->patient_identity_id,
            purpose: null,
            consentGrantId: null,
            result: 'success',
            context: ['purpose' => $consent->purpose, 'notice_version' => $consent->notice_version] + $context,
            actorUserId: $this->currentUser->id(),
            actingOrganizationId: $consent->organization_id,
        ));
        $this->audit->flush();
    }
}
