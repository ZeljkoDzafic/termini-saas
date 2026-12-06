<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Odontogram\Exceptions;

use App\Domain\Clinical\Odontogram\FdiToothCode;
use App\Domain\Clinical\Odontogram\ToothSurface;
use InvalidArgumentException;

/**
 * docs/product/PRODUCT.md: povrsine M/O/D/B/L/I. Bacena kad se pokusa dodijeliti povrsina koja
 * anatomski ne postoji na datom tipu zuba (npr. incizalna na molaru, okluzalna na sjekutica).
 */
final class InvalidToothSurfaceException extends InvalidArgumentException
{
    public static function forTooth(ToothSurface $surface, FdiToothCode $tooth): self
    {
        return new self(sprintf(
            'Povrsina "%s" nije validna za zub %s (%s).',
            $surface->value,
            $tooth->value(),
            $tooth->isAnterior() ? 'prednji zub nema okluzalnu povrsinu' : 'postrani zub nema incizalnu povrsinu',
        ));
    }
}
