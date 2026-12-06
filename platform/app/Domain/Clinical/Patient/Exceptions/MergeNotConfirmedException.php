<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Patient\Exceptions;

use InvalidArgumentException;

/**
 * T202 / FR-003: "spajanje zahtijeva eksplicitnu ljudsku potvrdu." Bacena kad
 * PatientMerger::merge() dobije prazan/nedostajuci $confirmedByUserId — spajanje BEZ
 * eksplicitne potvrde se nikad ne izvrsava, cak ni programski.
 */
final class MergeNotConfirmedException extends InvalidArgumentException
{
    public static function missingConfirmation(): self
    {
        return new self('Spajanje pacijentskih identiteta zahtijeva eksplicitnu ljudsku potvrdu (confirmedByUserId) — FR-003.');
    }
}
