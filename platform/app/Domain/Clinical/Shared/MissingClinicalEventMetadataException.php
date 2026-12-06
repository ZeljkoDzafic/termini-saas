<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Shared;

use InvalidArgumentException;

/**
 * spec.md US-03 acceptance: "svaki klinički događaj ima autora, ordinaciju, vrijeme i izvor."
 * Bacena kad servisni sloj pokusa upisati klinicki dogadjaj bez jednog od ta cetiri podatka —
 * dodatna linija odbrane pored NOT NULL kolona u bazi (vidi ClinicalEventMetadata).
 */
final class MissingClinicalEventMetadataException extends InvalidArgumentException
{
    /**
     * @param  list<string>  $missingFields
     */
    public function __construct(array $missingFields)
    {
        parent::__construct(sprintf(
            'Klinicki dogadjaj nema obavezne podatke (spec.md US-03): %s.',
            implode(', ', $missingFields),
        ));
    }
}
