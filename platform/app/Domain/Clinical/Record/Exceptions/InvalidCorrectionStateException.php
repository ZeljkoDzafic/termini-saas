<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Record\Exceptions;

use LogicException;

/**
 * Bacena kad se pokusa korekcija (VersionedRecordService::correct()) nad zapisom koji nije u
 * stanju 'signed' — korekcija ima smisla samo nad vec potpisanim zapisom (Ustav §4). Draft se
 * mijenja obicnim update()-om; corrected/entered_in_error se vise ne mogu dalje ispravljati
 * direktno (treba ispraviti nasljednika u lancu, ne staru verziju).
 */
final class InvalidCorrectionStateException extends LogicException
{
    public static function forStatus(string $currentStatus): self
    {
        return new self(sprintf(
            "Ustav §4: korekcija je moguca samo nad potpisanim ('signed') zapisom, trenutni status je '%s'.",
            $currentStatus,
        ));
    }
}
