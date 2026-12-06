<?php

declare(strict_types=1);

namespace App\Domain\Onboarding;

use RuntimeException;

final class SignupException extends RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct('Registracija nije moguca: '.$reason);
    }
}
