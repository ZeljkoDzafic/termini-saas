<?php

declare(strict_types=1);

namespace App\Support\Authorization;

/**
 * 8 uloga iz docs/security/SECURITY-PRIVACY.md § "Predložene uloge". Vrijednost mora odgovarati
 * onome što se upisuje u organization_memberships.role (plain text kolona, bez DB CHECK-a —
 * validacija skupa vrijednosti je namjerno u aplikacionom sloju, vidi TenantMembershipChecker).
 */
enum Role: string
{
    case OwnerAdmin = 'owner_admin';
    case Dentist = 'dentist';
    case HygienistAssistant = 'hygienist_assistant';
    case Reception = 'reception';
    case Finance = 'finance';
    case ExternalSpecialist = 'external_specialist';
    case AuditorDpo = 'auditor_dpo';
    case PatientGuardian = 'patient_guardian';
}
