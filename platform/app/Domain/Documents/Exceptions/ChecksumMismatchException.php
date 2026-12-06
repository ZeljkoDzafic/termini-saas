<?php

declare(strict_types=1);

namespace App\Domain\Documents\Exceptions;

use RuntimeException;

/**
 * spec.md US-05 acceptance: "checksum se validira." Bacena kad prijavljeni sha256 ne odgovara
 * stvarnom sadrzaju fajla procitanom iz storage-a — sprjecava potvrdu ostecenog/izmijenjenog
 * uploada.
 */
final class ChecksumMismatchException extends RuntimeException
{
    public static function forObject(string $objectKey, string $expected, string $actual): self
    {
        return new self(sprintf(
            'Checksum se ne poklapa za "%s": prijavljeno "%s", izracunato "%s".',
            $objectKey,
            $expected,
            $actual,
        ));
    }
}
