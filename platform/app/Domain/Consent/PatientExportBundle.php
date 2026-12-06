<?php

declare(strict_types=1);

namespace App\Domain\Consent;

/**
 * T406 — paket koji `PatientExportService::export()` vraca: pacijentov sopstveni (dekriptovani)
 * identitet, lokalni zapisi kod svake ordinacije sa kojom ima odnos, i ko/kad je pristupio
 * njegovom kartonu (access_audit_logs filtriran po patient_identity_id).
 */
final readonly class PatientExportBundle
{
    /**
     * @param  array<string, mixed>  $identity
     * @param  list<array<string, mixed>>  $organizationRecords
     * @param  list<array<string, mixed>>  $accessLog
     */
    public function __construct(
        public array $identity,
        public array $organizationRecords,
        public array $accessLog,
    ) {}
}
