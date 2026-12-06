<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Odontogram;

// spec.md US-04: "procedure mogu obuhvatiti ... cijelu vilicu" — gornja, donja ili cijela usta.
enum Jaw: string
{
    case Upper = 'upper';
    case Lower = 'lower';
    case Full = 'full';
}
