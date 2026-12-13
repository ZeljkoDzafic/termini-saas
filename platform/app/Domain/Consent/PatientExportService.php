<?php

declare(strict_types=1);

namespace App\Domain\Consent;

use App\Domain\Clinical\Shared\EncryptedBinary;
use App\Support\Tenancy\CrossTenantAccess;
use App\Domain\Identity\CurrentUserContext;
use App\Models\AccessAuditLog;
use App\Models\OrganizationPatientRecord;
use App\Models\PatientIdentity;
use App\Models\PracticeRelationship;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use App\Support\Authorization\Purpose;
use App\Support\Tenancy\SetsPostgresTenantVariable;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * T406 — pacijent izvozi sopstveni zapis i vidi ko ga je i kad pristupio.
 *
 * `organization_patient_records` je RLS-pokrivena tabela (migracija
 * 0001_01_01_000013_enable_row_level_security, FORCE ROW LEVEL SECURITY) i `App\Models\
 * OrganizationPatientRecord` koristi BelongsToTenant global scope koji baca
 * MissingTenantContextException ako TenantContext nije postavljen. Patient-facing rute (ova
 * usluga) NAMJERNO ne prolaze kroz "tenant"/"tenant.required" middleware jer pacijent nije clan
 * nijedne tenant organizacije (isto obrazlozenje kao ConsentGrant — vidi taj model), pa ni
 * aplikacioni TenantContext ni PostgreSQL `termini.organization_id` nisu vec postavljeni kao u
 * ordinacijskom toku.
 *
 * Ovo NIJE zaobilazenje tenant izolacije nego LEGITIMAN agregat PREKO organizacija na zahtjev
 * samog globalnog identiteta ciji je to podatak (isti princip kao App\Support\Authorization\
 * AccessEvaluator koji takodje legitimno cita van "trenutne" organizacije radi consent
 * provjere) — zato se za SVAKU organizaciju sa kojom pacijent ima practice_relationship
 * eksplicitno otvara transakcija i postavlja i aplikacioni (TenantContext) i PostgreSQL
 * (SetsPostgresTenantVariable) kontekst prije citanja, po istom obrascu kao
 * App\Http\Middleware\ResolveTenant.
 *
 * `practice_relationships` NIJE na RLS listi (migracija 0001_01_01_000013) pa se preko nje
 * bezbjedno otkriva SA KOJIM organizacijama pacijent uopste ima odnos, bez potrebe za tenant
 * kontekstom — isti obrazac kao AccessEvaluator::evaluateCareRelationship().
 */
final class PatientExportService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly CurrentUserContext $currentUserContext,
        private readonly TenantContext $tenantContext,
        private readonly SetsPostgresTenantVariable $tenantVariable,
    ) {}

    public function export(PatientIdentity $patient): PatientExportBundle
    {
        $bundle = new PatientExportBundle(
            identity: $this->identity($patient),
            organizationRecords: $this->organizationRecords($patient),
            accessLog: $this->accessLog($patient),
        );

        $this->auditLogger->record(new AuditEvent(
            action: 'patient.export',
            resourceType: 'patient_identities',
            resourceId: $patient->id,
            patientIdentityId: $patient->id,
            purpose: Purpose::PatientSelfService->value,
            consentGrantId: null,
            result: 'success',
            context: [],
            actorUserId: $this->currentUserContext->id(),
            actingOrganizationId: null,
        ));

        // T406 acceptance: "export zahtjev sam po sebi generise audit zapis". Flush-uje se ODMAH
        // umjesto da se cijeka App\Http\Middleware\AuditRequest (globalni middleware koji inace
        // radi flush na kraju HTTP zahtjeva) jer export() mora garantovati upis i kad se pozove
        // van HTTP toka (testovi, buduci artisan/queue posao).
        $this->auditLogger->flush();

        return $bundle;
    }

    /**
     * @return array<string, mixed>
     */
    private function identity(PatientIdentity $patient): array
    {
        return [
            'id' => $patient->id,
            'legal_name' => EncryptedBinary::decrypt($patient->legal_name_enc),
            'date_of_birth' => EncryptedBinary::decrypt($patient->date_of_birth_enc),
            'contact' => EncryptedBinary::decrypt($patient->contact_enc),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function organizationRecords(PatientIdentity $patient): array
    {
        $organizationIds = CrossTenantAccess::forPatient($patient->id, static fn () => PracticeRelationship::withoutTenantScope()
            ->where('patient_identity_id', $patient->id)
            ->pluck('organization_id'))
            ->unique();

        $records = [];

        foreach ($organizationIds as $organizationId) {
            // pluck('organization_id') vraca Collection<int, mixed> iz Larastan perspektive iako
            // je kolona uuid — is_string() suzava tip umjesto (string) casta (isti obrazac kao
            // App\Support\Audit\ReadAuditAggregator::stringAttribute()).
            if (! is_string($organizationId)) {
                continue;
            }

            /** @var array{records: list<OrganizationPatientRecord>, appointments: list<array<string, mixed>>} $scoped */
            $scoped = DB::transaction(function () use ($organizationId, $patient): array {
                $this->tenantVariable->set($organizationId);

                return $this->tenantContext->runFor(
                    $organizationId,
                    fn (): array => [
                        'records' => OrganizationPatientRecord::query()
                            ->where('patient_identity_id', $patient->id)
                            ->get()
                            ->all(),
                        // Termini klijenta kod ovog biznisa (bez klinickog sadrzaja; samo vrijeme, status, izvor).
                        'appointments' => array_values(array_map(
                            static fn (object $row): array => (array) $row,
                            DB::table('appointments')
                                ->where('organization_id', $organizationId)
                                ->where('patient_identity_id', $patient->id)
                                ->orderBy('created_at')
                                ->get(['id', 'service_id', 'provider_id', 'status', 'source', DB::raw('lower(slot) as starts_at'), DB::raw('upper(slot) as ends_at')])
                                ->all(),
                        )),
                    ],
                );
            });

            if ($scoped['records'] === [] && $scoped['appointments'] !== []) {
                // Klijent ima termine kod biznisa, ali nema zapis klijenta: termini se svejedno izvoze.
                $records[] = [
                    'id' => null,
                    'organization_id' => $organizationId,
                    'local_record_number' => null,
                    'status' => null,
                    'alerts_summary' => [],
                    'marketing_opt_in' => false,
                    'appointments' => $scoped['appointments'],
                ];
            }

            foreach ($scoped['records'] as $record) {
                $records[] = [
                    'id' => $record->id,
                    'organization_id' => $record->organization_id,
                    'local_record_number' => $record->local_record_number,
                    'status' => $record->status,
                    'alerts_summary' => $record->alerts_summary,
                    'marketing_opt_in' => $record->marketing_opt_in,
                    'appointments' => $scoped['appointments'],
                ];
            }
        }

        return $records;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function accessLog(PatientIdentity $patient): array
    {
        $rows = AccessAuditLog::query()
            ->where('patient_identity_id', $patient->id)
            ->orderByDesc('occurred_at')
            ->get()
            ->map(fn (AccessAuditLog $log): array => [
                'occurred_at' => $log->occurred_at->toIso8601String(),
                'actor_user_id' => $log->actor_user_id,
                'acting_organization_id' => $log->acting_organization_id,
                'action' => $log->action,
                'resource_type' => $log->resource_type,
                'purpose' => $log->purpose,
                'consent_grant_id' => $log->consent_grant_id,
                'result' => $log->result,
            ])
            ->all();

        // array_values() (ne Collection::values()) jer PHPStan-ov builtin stub za nju garantuje
        // list<T> povratni tip; Collection::values()->all() to ne dokazuje staticki na level max.
        return array_values($rows);
    }
}
