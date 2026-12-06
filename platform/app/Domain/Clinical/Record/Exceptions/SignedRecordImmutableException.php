<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Record\Exceptions;

use RuntimeException;

/**
 * Ustav §4: "Potpisana bilješka, procedura, nalaz ili saglasnost ne mijenja se bez nove
 * verzije, autora, razloga i vremena." Bacena kad se pokusa direktan update() nad zapisom koji
 * vise nije 'draft' — jedini dalji put je VersionedRecordService::correct().
 */
final class SignedRecordImmutableException extends RuntimeException
{
    public static function forModel(string $modelClass, string $id): self
    {
        return new self(sprintf(
            "Ustav §4: %s (%s) nije vise 'draft' i ne moze se direktno mijenjati — koristite VersionedRecordService::correct().",
            $modelClass,
            $id,
        ));
    }
}
