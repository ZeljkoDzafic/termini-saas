<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Triage;

/**
 * Hitnost trijažnog rezultata. `triage_assessments.urgency` je slobodan tekst u bazi (nema CHECK
 * enum — contracts/openapi.yaml TriageResult.urgency komentar) — ovaj PHP enum je samo interna
 * sigurnost tipova pri gradnji izlaza unutar App\Domain\Clinical\Triage\*; u bazu se upisuje
 * `->value` string.
 */
enum TriageUrgency: string
{
    case Routine = 'routine';
    case Soon = 'soon';
    case Urgent = 'urgent';
    case Emergency = 'emergency';
}
