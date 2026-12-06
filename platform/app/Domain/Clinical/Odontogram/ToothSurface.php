<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Odontogram;

/**
 * docs/product/PRODUCT.md — Odontogram: "povrsine M/O/D/B/L/I". Backed enum jer surfaces se
 * cuva u bazi kao text[] (tooth_events.surfaces, App\Support\Database\ArrayOfStringsCast).
 */
enum ToothSurface: string
{
    case Mesial = 'M';
    case Occlusal = 'O';
    case Distal = 'D';
    case Buccal = 'B';
    case Lingual = 'L';
    case Incisal = 'I';

    /**
     * Anatomska validacija: okluzalna povrsina postoji samo na postranim zubima (pretkutnjaci,
     * kutnjaci); incizalna samo na prednjim (sjekutici, ocnjaci). Mezijalna/distalna/bukalna/
     * lingvalna postoje na svim zubima.
     *
     * @return list<self>
     */
    public static function allowedFor(FdiToothCode $tooth): array
    {
        return $tooth->isAnterior()
            ? [self::Mesial, self::Distal, self::Buccal, self::Lingual, self::Incisal]
            : [self::Mesial, self::Distal, self::Buccal, self::Lingual, self::Occlusal];
    }

    public function isValidFor(FdiToothCode $tooth): bool
    {
        return in_array($this, self::allowedFor($tooth), true);
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
