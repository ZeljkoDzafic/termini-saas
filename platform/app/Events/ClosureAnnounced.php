<?php

declare(strict_types=1);

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * ARCHITECTURE.md "Eventi". Emitovan iz App\Domain\Availability\ClosureService::publish() kad je
 * zatvaranje objavljeno (svi pogodjeni potvrdjeni termini su vec rijeseni — vidi
 * UnresolvedAppointmentImpactException).
 */
final class ClosureAnnounced
{
    use Dispatchable;

    public function __construct(public readonly string $closureId) {}
}
