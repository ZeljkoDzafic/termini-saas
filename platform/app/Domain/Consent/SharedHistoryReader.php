<?php

declare(strict_types=1);

namespace App\Domain\Consent;

use App\Enums\ClinicalRecordStatus;
use App\Enums\ConsentStatus;
use App\Models\ConsentGrant;
use App\Models\Organization;
use App\Models\PatientIdentity;
use App\Models\PracticeRelationship;
use App\Models\User;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use App\Support\Authorization\AccessEvaluator;
use App\Support\Authorization\Permission;
use App\Support\Authorization\Purpose;
use App\Support\Tenancy\SetsPostgresTenantVariable;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Cross-tenant citanje istorije pacijenta UZ AKTIVAN consent_grant (AGENTS.md: "cross-tenant
 * citanje ... ide samo uz aktivan consent_grant — nikad automatski po globalnom identitetu").
 *
 * Tri brave, sve tri obavezne:
 *  1. AccessEvaluator: korisnik ima ClinicalRead u ordinaciji primaocu, a care_relationship
 *     prolazi (aktivan grant za tog pacijenta i tu ordinaciju).
 *  2. Grant odredjuje IZVORE (source_organization_ids; prazno = "svi moji izvori", tj. ordinacije
 *     sa kojima pacijent ima aktivan odnos) i KATEGORIJE (scopes). Cita se samo presjek.
 *  3. Svaki izvor se cita u svojoj transakciji sa RLS promjenljivom TOG izvora, uz eksplicitan
 *     organization_id + patient_identity_id filter (troslojna izolacija iz AGENTS.md). Poslije
 *     se RLS promjenljiva vraca na primaoca, jer je spoljna transakcija (ResolveTenant) i dalje
 *     otvorena, a set_config(..., true) u otpustenom savepointu ostaje na snazi.
 *
 * Svako citanje (izvor x kategorija) je audit dogadjaj sa consent_grant_id, pa pacijent u
 * portalu ("Ko je pristupao") vidi ko je i kada gledao.
 *
 * Dokumenti: samo naziv i datum (bez preuzimanja) — preuzimanje tudjeg fajla je zaseban tok.
 *
 * Grant vazi samo za svrhu za koju je izdat: citanje je uvijek Purpose::Treatment, pa se uzimaju
 * samo grantovi sa purpose = treatment (grant za drugu svrhu ne otvara klinicke podatke).
 *
 * Lijekovi i nalazi zuba dijele se samo kao TRENUTNO vazeci zapisi (record_status = signed):
 * draft nije potpisan, corrected je zamijenjen novom verzijom (supersedes_id), a entered_in_error
 * nikad nije bio vazeci (isto pravilo kao OdontogramProjector za trenutni prikaz). Primalac bez
 * oznake ispravke ne smije vidjeti staru i novu dozu kao dva ravnopravna lijeka.
 */
final class SharedHistoryReader
{
    public const SCOPES = ['allergies', 'medications', 'dental_history', 'documents'];

    public function __construct(
        private readonly AccessEvaluator $accessEvaluator,
        private readonly AuditLogger $auditLogger,
        private readonly SetsPostgresTenantVariable $tenantVariable,
        private readonly TenantContext $tenantContext,
    ) {}

    /**
     * Jeftina provjera (bez citanja klinickih podataka): ima li aktivan grant za ovaj par.
     */
    public function hasActiveGrant(string $recipientOrganizationId, string $patientIdentityId): bool
    {
        return $this->activeGrants($recipientOrganizationId, $patientIdentityId) !== [];
    }

    /**
     * @return list<array{organization: string, scopes: list<string>, granted_until: ?string, allergies: list<array{text: string, critical: bool, reaction: ?string}>, medications: list<array{text: string, dosage: ?string, status: string}>, dental_history: list<array{date: string, tooth: string, code: string}>, documents: list<array{name: string, date: string}>}>
     */
    public function read(User $user, Organization $recipient, PatientIdentity $patient): array
    {
        $decision = $this->accessEvaluator->evaluate(
            $user,
            $recipient,
            Permission::ClinicalRead,
            Purpose::Treatment,
            Permission::ClinicalRead->defaultScope(),
            $patient,
        );

        if (! $decision->allowed) {
            return [];
        }

        // Izvor -> [grant, scopes] (ako vise grantova pokriva isti izvor, kategorije se spajaju).
        $sources = [];

        foreach ($this->activeGrants($recipient->id, $patient->id) as $grant) {
            $sourceIds = $grant->source_organization_ids !== []
                ? $grant->source_organization_ids
                : $this->relatedOrganizations($patient->id);

            foreach ($sourceIds as $sourceId) {
                if ($sourceId === $recipient->id) {
                    continue;
                }

                $sources[$sourceId]['grant'] ??= $grant;
                $sources[$sourceId]['scopes'] = array_values(array_unique([
                    ...($sources[$sourceId]['scopes'] ?? []),
                    ...array_values(array_intersect($grant->scopes, self::SCOPES)),
                ]));
                $until = $grant->valid_until?->format('d.m.Y.');
                $sources[$sourceId]['until'] = $until;
            }
        }

        $out = [];

        try {
            foreach ($sources as $sourceId => $source) {
                $organization = Organization::query()->find($sourceId);

                if (! $organization instanceof Organization || $source['scopes'] === []) {
                    continue;
                }

                $data = DB::transaction(function () use ($sourceId, $patient, $source): array {
                    $this->tenantVariable->set($sourceId);

                    return $this->tenantContext->runFor($sourceId, fn (): array => $this->readSource($sourceId, $patient->id, $source['scopes']));
                });

                foreach ($source['scopes'] as $scope) {
                    $this->audit($user, $recipient, $patient, $source['grant'], $sourceId, $scope, count($data[$scope] ?? []));
                }

                $out[] = [
                    'organization' => $organization->public_name,
                    'scopes' => $source['scopes'],
                    'granted_until' => $source['until'],
                    'allergies' => $data['allergies'] ?? [],
                    'medications' => $data['medications'] ?? [],
                    'dental_history' => $data['dental_history'] ?? [],
                    'documents' => $data['documents'] ?? [],
                ];
            }
        } finally {
            if (DB::transactionLevel() > 0) {
                $this->tenantVariable->set($recipient->id);
            }
        }

        $this->auditLogger->flush();

        return $out;
    }

    /**
     * @param  list<string>  $scopes
     * @return array{allergies?: list<array{text: string, critical: bool, reaction: ?string}>, medications?: list<array{text: string, dosage: ?string, status: string}>, dental_history?: list<array{date: string, tooth: string, code: string}>, documents?: list<array{name: string, date: string}>}
     */
    private function readSource(string $sourceId, string $patientId, array $scopes): array
    {
        $data = [];

        if (in_array('allergies', $scopes, true)) {
            $data['allergies'] = DB::table('allergies')
                ->where('organization_id', $sourceId)
                ->where('patient_identity_id', $patientId)
                ->orderByDesc('recorded_at')
                ->limit(50)
                ->get(['substance_text', 'criticality', 'reaction'])
                ->map(fn (object $r): array => [
                    'text' => self::str($r->substance_text),
                    'critical' => $r->criticality === 'high',
                    'reaction' => is_string($r->reaction) && $r->reaction !== '' ? $r->reaction : null,
                ])->values()->all();
        }

        if (in_array('medications', $scopes, true)) {
            $data['medications'] = DB::table('medications')
                ->where('organization_id', $sourceId)
                ->where('patient_identity_id', $patientId)
                ->where('record_status', ClinicalRecordStatus::Signed->value)
                ->orderByDesc('effective_at')
                ->limit(50)
                ->get(['medication_text', 'dosage_text', 'medication_status'])
                ->map(fn (object $r): array => [
                    'text' => self::str($r->medication_text),
                    'dosage' => is_string($r->dosage_text) && $r->dosage_text !== '' ? $r->dosage_text : null,
                    'status' => self::str($r->medication_status),
                ])->values()->all();
        }

        if (in_array('dental_history', $scopes, true)) {
            $data['dental_history'] = DB::table('tooth_events')
                ->where('organization_id', $sourceId)
                ->where('patient_identity_id', $patientId)
                ->where('record_status', ClinicalRecordStatus::Signed->value)
                ->orderByDesc('effective_at')
                ->limit(80)
                ->get(['effective_at', 'tooth_code', 'clinical_code'])
                ->map(fn (object $r): array => [
                    'date' => CarbonImmutable::parse(self::str($r->effective_at))->format('d.m.Y.'),
                    'tooth' => self::str($r->tooth_code),
                    'code' => self::str($r->clinical_code),
                ])->values()->all();
        }

        if (in_array('documents', $scopes, true)) {
            $data['documents'] = DB::table('documents')
                ->where('organization_id', $sourceId)
                ->where('patient_identity_id', $patientId)
                ->orderByDesc('created_at')
                ->limit(50)
                ->get(['filename', 'created_at'])
                ->map(fn (object $r): array => [
                    'name' => self::str($r->filename),
                    'date' => CarbonImmutable::parse(self::str($r->created_at))->format('d.m.Y.'),
                ])->values()->all();
        }

        return array_map(static fn (array $rows): array => array_values($rows), $data);
    }

    /**
     * @return list<ConsentGrant>
     */
    private function activeGrants(string $recipientOrganizationId, string $patientIdentityId): array
    {
        $now = Carbon::now();

        return array_values(ConsentGrant::query()
            ->where('patient_identity_id', $patientIdentityId)
            ->where('recipient_organization_id', $recipientOrganizationId)
            ->where('purpose', Purpose::Treatment->value)
            ->where('status', ConsentStatus::Active)
            ->whereNull('revoked_at')
            ->where('valid_from', '<=', $now)
            ->where(fn ($q) => $q->whereNull('valid_until')->orWhere('valid_until', '>=', $now))
            ->orderBy('created_at')
            ->get()
            ->all());
    }

    /**
     * "Svi moji izvori": ordinacije sa kojima pacijent ima aktivan odnos.
     *
     * @return list<string>
     */
    private function relatedOrganizations(string $patientIdentityId): array
    {
        return array_values(array_filter(
            PracticeRelationship::withoutTenantScope()
                ->where('patient_identity_id', $patientIdentityId)
                ->where('status', 'active')
                ->pluck('organization_id')
                ->all(),
            'is_string',
        ));
    }

    private function audit(User $user, Organization $recipient, PatientIdentity $patient, ConsentGrant $grant, string $sourceId, string $scope, int $rows): void
    {
        $this->auditLogger->record(new AuditEvent(
            action: 'consent.shared_read',
            resourceType: match ($scope) {
                'dental_history' => 'tooth_events',
                default => $scope,
            },
            resourceId: null,
            patientIdentityId: $patient->id,
            purpose: Purpose::Treatment->value,
            consentGrantId: $grant->id,
            result: 'success',
            context: ['source_organization_id' => $sourceId, 'scope' => $scope, 'rows' => $rows],
            actorUserId: $user->id,
            actingOrganizationId: $recipient->id,
        ));
    }

    private static function str(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}
