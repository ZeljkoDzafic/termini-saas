<?php

declare(strict_types=1);

namespace App\Enums;

// db/schema.sql sekcija 10 — document_links.linked_type CHECK constraint. linked_id je
// polimorfna referenca bez FK; ovaj enum ogranicava linked_type na tabele koje je aplikacija
// odobrila da mogu imati prilozen dokument.
enum DocumentLinkType: string
{
    case Encounter = 'encounter';
    case ClinicalNote = 'clinical_note';
    case ToothEvent = 'tooth_event';
    case TreatmentPlan = 'treatment_plan';
    case Procedure = 'procedure';
    case Appointment = 'appointment';
    case TriageAssessment = 'triage_assessment';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
