<?php

declare(strict_types=1);

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * ARCHITECTURE.md "Eventi". Emitovan kad se `location_opening_hours` promijeni za lokaciju —
 * koristan za invalidaciju availability keša (ARCHITECTURE.md "Keš i pretraga").
 */
final class OpeningHoursChanged
{
    use Dispatchable;

    public function __construct(public readonly string $locationId) {}
}
