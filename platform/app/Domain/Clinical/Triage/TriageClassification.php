<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Triage;

/**
 * Rezultat App\Domain\Clinical\Triage\TriageRules prije upisa u TriageAssessment.output — vidi
 * App\Domain\Clinical\Triage\TriageOutputValidator za obavezan oblik `toOutputArray()` rezultata.
 */
final readonly class TriageClassification
{
    /**
     * @param  array{min_minutes: int, max_minutes: int}|null  $durationRange
     */
    public function __construct(
        public string $category,
        public TriageUrgency $urgency,
        public string $specialty,
        public string $rationale,
        public float $confidence,
        public ?array $durationRange,
    ) {}

    /**
     * @return array{category: string, urgency: string, specialty: string, rationale: string, confidence: float, duration_range: array{min_minutes: int, max_minutes: int}|null}
     */
    public function toOutputArray(): array
    {
        return [
            'category' => $this->category,
            'urgency' => $this->urgency->value,
            'specialty' => $this->specialty,
            'rationale' => $this->rationale,
            'confidence' => $this->confidence,
            'duration_range' => $this->durationRange,
        ];
    }
}
