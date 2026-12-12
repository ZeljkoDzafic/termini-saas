<?php

declare(strict_types=1);

namespace App\Domain\Tables;

/**
 * Sto kao ulaz za dodjelu (bez baze): id, zona, kapacitet i da li se smije spajati.
 */
final readonly class TableUnit
{
    public function __construct(
        public string $id,
        public string $areaId,
        public int $min,
        public int $max,
        public bool $combinable,
        public int $position = 0,
        public string $label = '',
    ) {}
}
