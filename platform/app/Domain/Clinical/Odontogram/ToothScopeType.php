<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Odontogram;

// spec.md US-04 acceptance: "procedure mogu obuhvatiti zub, povrsinu, regiju ili cijelu vilicu."
enum ToothScopeType: string
{
    case Tooth = 'tooth';
    case Surface = 'surface';
    case Region = 'region';
    case Jaw = 'jaw';
}
