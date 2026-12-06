<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Odontogram;

/**
 * T205 (prikazni sloj) — jedna celija SVG odontograma: FDI kod + pozicija u gridu (kolona/red,
 * ne pikseli — Blade komponenta racuna stvarne SVG koordinate iz cell-size konstante, ovaj
 * objekat je cisto podatkovni, framework-agnostican).
 *
 * $row: 0 = gornja vilica, 1 = donja vilica.
 * $column: 0 je krajnje LIJEVO na slici (pogled na pacijenta, vidi
 * OdontogramChartViewModel::gridPosition() za puno obrazlozenje ogledanja lijevo/desno).
 */
final readonly class ToothChartEntry
{
    public function __construct(
        public string $fdiCode,
        public int $column,
        public int $row,
        public ToothChartCategory $category,
    ) {}
}
