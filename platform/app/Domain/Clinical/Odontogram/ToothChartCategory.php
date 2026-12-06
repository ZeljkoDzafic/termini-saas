<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Odontogram;

/**
 * T205 (prikazni sloj) — vizuelna kategorija jednog zuba na SVG odontogramu, ADR-0004 / spec.md
 * US-04: "prikaz razlikuje postojeće, planirano, završeno i problem." Ovo NIJE novi klinicki
 * koncept — samo preslikavanje cetiri OdontogramSnapshot kategorije (postojece/planirano/
 * zavrseno/problem, vidi OdontogramSnapshot komentar) na boju/stil za Blade komponentu.
 *
 * `None` pokriva zub bez ijednog dogadjaja u projekciji — chart i dalje crta svih 32 (ili 20)
 * zuba (kompletna FDI mapa), prazan zub samo nema popunjenu boju.
 */
enum ToothChartCategory: string
{
    case Existing = 'existing';
    case Planned = 'planned';
    case Completed = 'completed';
    case Problem = 'problem';
    case None = 'none';

    public function label(): string
    {
        return match ($this) {
            self::Existing => 'Postojeće',
            self::Planned => 'Planirano',
            self::Completed => 'Završeno',
            self::Problem => 'Problem',
            self::None => 'Bez nalaza',
        };
    }

    /**
     * Tailwind-kompatibilne hex vrijednosti (gray/blue/emerald/red skale) — biraju se kao
     * konstante ovdje umjesto Tailwind klasa jer se crtaju kao SVG `fill`/`stroke` atributi, ne
     * kao CSS klase na HTML elementu.
     */
    public function fillColor(): string
    {
        return match ($this) {
            self::Existing => '#9CA3AF',
            self::Planned => '#93C5FD',
            self::Completed => '#6EE7B7',
            self::Problem => '#FCA5A5',
            self::None => '#F3F4F6',
        };
    }

    public function strokeColor(): string
    {
        return match ($this) {
            self::Existing => '#4B5563',
            self::Planned => '#2563EB',
            self::Completed => '#059669',
            self::Problem => '#DC2626',
            self::None => '#D1D5DB',
        };
    }

    /**
     * Planirano se dodatno razlikuje isprekidanim rubom (ne samo bojom) — accessibility/QA
     * razlog iz ADR-0004: SVG mora nositi razliku i bez oslanjanja samo na boju.
     */
    public function isDashed(): bool
    {
        return $this === self::Planned;
    }
}
