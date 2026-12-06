<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Triage;

use RuntimeException;

/**
 * Bačen kad App\Domain\Clinical\Triage\TriageOutputValidator odbije oblik strukturisanog izlaza
 * PRIJE nego što stigne do upisa u TriageAssessment.output — fail-fast, nikad ne čuvaj neispravan
 * oblik (T602 "izlaz ... prolazi JSON schema validaciju").
 */
final class TriageOutputValidationException extends RuntimeException {}
