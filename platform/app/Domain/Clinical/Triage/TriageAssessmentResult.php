<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Triage;

use App\Domain\Emergency\EmergencyResponse;
use App\Models\TriageAssessment;
use LogicException;

/**
 * Povratna vrijednost TriageService::assess() — NAMJERNO omotava TriageAssessment umjesto da ga
 * vraća golog, jer $emergencyRouting NIKAD ne smije biti izostavljen kad je crvena zastavica
 * podignuta (Ustav §1 / T905). Provjera je u KONSTRUKTORU, ne u pozivaocu — nijedan pozivalac
 * (budući HTTP kontroler, test, buduci kanal) ne može slučajno "zaboraviti" da provjeri
 * emergency routing, jer je strukturno nemoguće sastaviti ovaj objekat sa crvenom zastavicom
 * bez njega (konstruktor baca izuzetak).
 */
final readonly class TriageAssessmentResult
{
    public function __construct(
        public TriageAssessment $assessment,
        public bool $isRedFlag,
        public ?EmergencyResponse $emergencyRouting,
    ) {
        if ($this->isRedFlag && $this->emergencyRouting === null) {
            throw new LogicException(
                'Crvena zastavica bez popunjenog emergency_routing nikad ne smije napustiti TriageService (Ustav §1, T905).',
            );
        }
    }
}
