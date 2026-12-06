<?php

declare(strict_types=1);

namespace App\Support\Authorization;

/**
 * role_permission faktor formule pristupa. Mapiranje uloga → dozvole iz
 * docs/security/SECURITY-PRIVACY.md § "Predložene uloge":
 *   "Recepcija ne treba puni klinički sadržaj. Finance ne treba anamnezu. Eksterni specijalista
 *   dobija vremenski i sadržajno ograničen pristup." — Auditor/DPO smije čitati audit ali NE
 *   klinički sadržaj (tasks.md T004).
 */
final class RolePermissionMap
{
    /** @var array<string, list<Permission>> */
    private const array MAP = [
        // owner/admin: puna operativna kontrola nad ordinacijom, uključujući uvid u audit trag.
        'owner_admin' => [
            Permission::PatientRead,
            Permission::PatientWrite,
            Permission::ClinicalRead,
            Permission::ClinicalSign,
            Permission::AppointmentManage,
            Permission::BillingRead,
            Permission::BillingManage,
            Permission::AuditRead,
            Permission::ProviderVerify,
            Permission::ClosureManage,
            Permission::DutyManage,
        ],
        'dentist' => [
            Permission::PatientRead,
            Permission::PatientWrite,
            Permission::ClinicalRead,
            Permission::ClinicalSign,
            Permission::AppointmentManage,
        ],
        'hygienist_assistant' => [
            Permission::PatientRead,
            Permission::ClinicalRead,
            Permission::AppointmentManage,
        ],
        // Recepcija ne treba puni klinički sadržaj — nema ClinicalRead/ClinicalSign.
        'reception' => [
            Permission::PatientRead,
            Permission::AppointmentManage,
        ],
        // Finance ne treba anamnezu — nema ClinicalRead/ClinicalSign, samo osnovni identitet
        // pacijenta (za fakturu) i finansijske podatke.
        'finance' => [
            Permission::PatientRead,
            Permission::BillingRead,
            Permission::BillingManage,
        ],
        // Eksterni specijalista: vremenski i sadržajno ograničen pristup — samo čitanje, i to
        // uz aktivan care_relationship/consent_grant (AccessEvaluator), nikad pisanje u tuđi karton.
        'external_specialist' => [
            Permission::PatientRead,
            Permission::ClinicalRead,
        ],
        // Auditor/DPO smije čitati audit, ali NE klinički sadržaj (tasks.md T004, izričito).
        'auditor_dpo' => [
            Permission::AuditRead,
        ],
        // Pacijent/staratelj kroz portal: uvid u vlastiti karton i zakazivanje (purpose
        // patient_self_service, provjereno u AccessEvaluator).
        'patient_guardian' => [
            Permission::PatientRead,
            Permission::ClinicalRead,
            Permission::AppointmentManage,
        ],
    ];

    public static function roleHasPermission(Role $role, Permission $permission): bool
    {
        return in_array($permission, self::permissionsFor($role), true);
    }

    /**
     * @return list<Permission>
     */
    public static function permissionsFor(Role $role): array
    {
        return self::MAP[$role->value];
    }
}
