<?php

declare(strict_types=1);

namespace App\Support\Authorization;

/**
 * Granularne dozvole iz tasks.md T004. Svaka dozvola nosi svoju "prirodnu" kategoriju podataka
 * (record_scope) i skup svrha za koje se smije koristiti (purpose) — ta dva faktora formule
 * pristupa su osobina ONOGA ŠTA se traži, ne KO traži (to je role_permission/tenant_membership).
 *
 * Napomena o "clinical write": specifikacija ne navodi zaseban "clinical.write". Pisanje/izmjena
 * NEPOTPISANOG kliničkog sadržaja (draft biljeska, nalaz, zubni događaj) tretira se kao dio
 * ClinicalSign dozvole — ista uloga koja smije potpisati (dentist) smije i pripremiti sadržaj
 * prije potpisa; ClinicalRead je isključivo za čitanje (hygienist/assistant, reception nema ni
 * to, eksterni specijalista, pacijent kroz portal).
 */
enum Permission: string
{
    case PatientRead = 'patient.read';
    case PatientWrite = 'patient.write';
    case ClinicalRead = 'clinical.read';
    case ClinicalSign = 'clinical.sign';
    case AppointmentManage = 'appointment.manage';
    case BillingRead = 'billing.read';
    // Spec 002 PX-04: cjenovnik, izdavanje racuna, evidencija uplate, storno.
    case BillingManage = 'billing.manage';
    case AuditRead = 'audit.read';
    case ProviderVerify = 'provider.verify';
    case ClosureManage = 'closure.manage';
    case DutyManage = 'duty.manage';

    /**
     * record_scope faktor: kojoj kategoriji podataka ova dozvola prirodno pripada.
     */
    public function defaultScope(): RecordScope
    {
        return match ($this) {
            self::PatientRead, self::PatientWrite, self::ProviderVerify => RecordScope::Administrative,
            self::ClinicalRead, self::ClinicalSign => RecordScope::Clinical,
            self::AppointmentManage, self::ClosureManage, self::DutyManage => RecordScope::Scheduling,
            self::BillingRead, self::BillingManage => RecordScope::Billing,
            self::AuditRead => RecordScope::Audit,
        };
    }

    /**
     * purpose faktor: sa kojim svrhama je dozvoljeno iskoristiti ovu dozvolu.
     *
     * @return list<Purpose>
     */
    public function allowedPurposes(): array
    {
        return match ($this) {
            self::PatientRead => [Purpose::Treatment, Purpose::Scheduling, Purpose::PatientSelfService, Purpose::BreakGlass],
            self::PatientWrite => [Purpose::Treatment],
            self::ClinicalRead => [Purpose::Treatment, Purpose::PatientSelfService, Purpose::BreakGlass],
            self::ClinicalSign => [Purpose::Treatment],
            self::AppointmentManage => [Purpose::Scheduling, Purpose::Treatment],
            self::BillingRead, self::BillingManage => [Purpose::Billing],
            self::AuditRead => [Purpose::Audit],
            self::ProviderVerify => [Purpose::Verification],
            self::ClosureManage => [Purpose::Scheduling],
            self::DutyManage => [Purpose::Scheduling],
        };
    }

    /**
     * care_relationship faktor se primjenjuje samo na dozvole vezane za konkretnog pacijenta —
     * ostale (appointment.manage bez pacijenta, audit.read, provider.verify, closure/duty
     * manage) nisu vezane za jedan karton pa taj faktor za njih nije primjenjiv (vidi
     * AccessEvaluator::evaluateCareRelationship).
     */
    public function isPatientScoped(): bool
    {
        return match ($this) {
            self::PatientRead, self::PatientWrite, self::ClinicalRead, self::ClinicalSign => true,
            default => false,
        };
    }
}
