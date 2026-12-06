<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Patient;

/**
 * T202 / FR-003: rezultat PatientDeduplicator::findCandidates() — NIKAD se ne koristi za
 * automatsko spajanje, samo se prezentuje osoblju radi rucne potvrde (PatientMerger::merge()).
 */
final readonly class PatientMatchCandidate
{
    /**
     * @param  list<string>  $matchedOn  razlozi poklapanja, npr. ['national_id'] ili ['name_similarity', 'date_of_birth']
     */
    public function __construct(
        public string $patientIdentityId,
        public float $score,
        public array $matchedOn,
    ) {}
}
