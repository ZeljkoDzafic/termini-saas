<?php

declare(strict_types=1);

namespace App\Domain\Emergency;

use RuntimeException;
use Throwable;

/**
 * ADR-0010 / T901: bacen kad objavljivanje dezurne smjene sudari sa `EXCLUDE USING gist
 * (location_id WITH =, slot WITH &&) WHERE (published)` — dvije objavljene smjene se ne smiju
 * preklapati na istoj lokaciji. Draft smjene i dalje mogu koegzistirati (constraint vazi samo za
 * published=true), pa se ovaj izuzetak baca iskljucivo pri PUBLISH tranziciji.
 */
final class OverlappingDutyShiftException extends RuntimeException
{
    public function __construct(string $message = 'Dezurna smjena se preklapa sa vec objavljenom smjenom na istoj lokaciji.', ?Throwable $previous = null)
    {
        parent::__construct($message, previous: $previous);
    }
}
