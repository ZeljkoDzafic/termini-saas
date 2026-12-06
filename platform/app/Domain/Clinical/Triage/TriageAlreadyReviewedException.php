<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Triage;

use RuntimeException;

/**
 * Bačen od App\Domain\Clinical\Triage\TriageReviewService kad se pokuša ponovni pregled već
 * pregledanog trijažnog rezultata (npr. dvostruk klik na "Pregledaj" u Filament panelu) —
 * uhvaćen u Filament akciji i prikazan kao notifikacija, nikad nehvatan 500 (isti obrazac kao
 * App\Domain\Availability\UnresolvedAppointmentImpactException u LocationClosuresTable).
 */
final class TriageAlreadyReviewedException extends RuntimeException {}
