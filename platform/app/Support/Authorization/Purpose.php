<?php

declare(strict_types=1);

namespace App\Support\Authorization;

/**
 * "purpose" faktor formule pristupa (docs/security/SECURITY-PRIVACY.md § Model pristupa):
 * allow = tenant_membership ∧ role_permission ∧ care_relationship ∧ purpose ∧ record_scope.
 *
 * Svrha ograničava ZA ŠTA se dozvola smije iskoristiti, nezavisno od toga da li korisnik ima
 * odgovarajuću ulogu — npr. isti "clinical.read" ne smije se iskoristiti za marketinšku svrhu.
 */
enum Purpose: string
{
    case Treatment = 'treatment';
    case Scheduling = 'scheduling';
    case Billing = 'billing';
    case Audit = 'audit';
    case Verification = 'verification';
    case BreakGlass = 'break_glass';
    case PatientSelfService = 'patient_self_service';
}
