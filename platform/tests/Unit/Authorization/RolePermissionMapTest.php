<?php

declare(strict_types=1);

namespace Tests\Unit\Authorization;

use App\Support\Authorization\Permission;
use App\Support\Authorization\Role;
use App\Support\Authorization\RolePermissionMap;
use Tests\TestCase;

/**
 * role_permission faktor formule pristupa (docs/security/SECURITY-PRIVACY.md § "Model
 * pristupa"), izolovano od baze — RolePermissionMap::MAP je čista PHP mapa (tasks.md T103/T404).
 * Ovi testovi dokazuju da je razdvajanje uloga iz "Predložene uloge" (SECURITY-PRIVACY.md)
 * stvarno implementirano, ne samo dokumentovano:
 *   - "Recepcija ne treba puni klinički sadržaj."
 *   - "Finance ne treba anamnezu."
 *   - "Auditor/DPO smije čitati audit ali NE klinički sadržaj."
 *
 * Nema DatabaseTransactions — ova klasa ne dira bazu ni TenantContext.
 */
final class RolePermissionMapTest extends TestCase
{
    public function test_reception_has_no_clinical_permissions(): void
    {
        $this->assertFalse(RolePermissionMap::roleHasPermission(Role::Reception, Permission::ClinicalRead));
        $this->assertFalse(RolePermissionMap::roleHasPermission(Role::Reception, Permission::ClinicalSign));
    }

    public function test_reception_can_manage_patients_and_appointments(): void
    {
        $this->assertTrue(RolePermissionMap::roleHasPermission(Role::Reception, Permission::PatientRead));
        $this->assertTrue(RolePermissionMap::roleHasPermission(Role::Reception, Permission::AppointmentManage));
    }

    public function test_finance_has_no_clinical_read(): void
    {
        $this->assertFalse(RolePermissionMap::roleHasPermission(Role::Finance, Permission::ClinicalRead));
        $this->assertFalse(RolePermissionMap::roleHasPermission(Role::Finance, Permission::ClinicalSign));
    }

    public function test_finance_can_read_billing_and_patient_identity(): void
    {
        $this->assertTrue(RolePermissionMap::roleHasPermission(Role::Finance, Permission::BillingRead));
        $this->assertTrue(RolePermissionMap::roleHasPermission(Role::Finance, Permission::PatientRead));
    }

    public function test_auditor_dpo_has_audit_read_but_not_clinical_read(): void
    {
        $this->assertTrue(RolePermissionMap::roleHasPermission(Role::AuditorDpo, Permission::AuditRead));
        $this->assertFalse(RolePermissionMap::roleHasPermission(Role::AuditorDpo, Permission::ClinicalRead));
        $this->assertFalse(RolePermissionMap::roleHasPermission(Role::AuditorDpo, Permission::ClinicalSign));
        $this->assertFalse(RolePermissionMap::roleHasPermission(Role::AuditorDpo, Permission::PatientRead));
    }

    public function test_dentist_has_clinical_read_and_clinical_sign(): void
    {
        $this->assertTrue(RolePermissionMap::roleHasPermission(Role::Dentist, Permission::ClinicalRead));
        $this->assertTrue(RolePermissionMap::roleHasPermission(Role::Dentist, Permission::ClinicalSign));
    }

    public function test_hygienist_assistant_can_read_clinical_but_not_sign(): void
    {
        $this->assertTrue(RolePermissionMap::roleHasPermission(Role::HygienistAssistant, Permission::ClinicalRead));
        $this->assertFalse(RolePermissionMap::roleHasPermission(Role::HygienistAssistant, Permission::ClinicalSign));
    }

    public function test_external_specialist_can_read_clinical_but_not_sign_or_write_patient(): void
    {
        $this->assertTrue(RolePermissionMap::roleHasPermission(Role::ExternalSpecialist, Permission::ClinicalRead));
        $this->assertFalse(RolePermissionMap::roleHasPermission(Role::ExternalSpecialist, Permission::ClinicalSign));
        $this->assertFalse(RolePermissionMap::roleHasPermission(Role::ExternalSpecialist, Permission::PatientWrite));
    }

    public function test_patient_guardian_can_read_own_record_but_not_sign_clinical_content(): void
    {
        $this->assertTrue(RolePermissionMap::roleHasPermission(Role::PatientGuardian, Permission::ClinicalRead));
        $this->assertFalse(RolePermissionMap::roleHasPermission(Role::PatientGuardian, Permission::ClinicalSign));
        $this->assertFalse(RolePermissionMap::roleHasPermission(Role::PatientGuardian, Permission::PatientWrite));
    }

    public function test_owner_admin_has_every_permission(): void
    {
        foreach (Permission::cases() as $permission) {
            $this->assertTrue(
                RolePermissionMap::roleHasPermission(Role::OwnerAdmin, $permission),
                sprintf('owner_admin bi trebao imati %s.', $permission->value)
            );
        }
    }

    /**
     * Dokumentuje kompletnu matricu iz jednog mjesta: svaka uloga definisana u Role enumu mora
     * imati unos u RolePermissionMap (permissionsFor() bi inace bacio Undefined array key), i
     * roleHasPermission() mora biti konzistentan sa permissionsFor() za svaku kombinaciju.
     */
    public function test_every_role_is_mapped_and_role_has_permission_matches_permissions_for(): void
    {
        foreach (Role::cases() as $role) {
            $permissions = RolePermissionMap::permissionsFor($role);

            foreach (Permission::cases() as $permission) {
                $this->assertSame(
                    in_array($permission, $permissions, true),
                    RolePermissionMap::roleHasPermission($role, $permission),
                    sprintf('roleHasPermission/permissionsFor neusaglašeni za %s/%s.', $role->value, $permission->value)
                );
            }
        }
    }
}
