<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Odontogram;

use App\Domain\Clinical\Odontogram\Exceptions\InvalidFdiToothCodeException;
use App\Enums\Dentition;
use Stringable;

/**
 * Ustav §6 / data-model.md "Odontogram": tooth_code je FDI (ISO 3950) numeracija.
 *
 * Value objekt, immutable. FDI kod ima dvije cifre: kvadrant (prva cifra) i pozicija zuba u
 * kvadrantu (druga cifra).
 *
 *  - stalni zubi: kvadranti 1-4, pozicije 1-8  → 11-18, 21-28, 31-38, 41-48;
 *  - mlijecni zubi: kvadranti 5-8, pozicije 1-5 → 51-55, 61-65, 71-75, 81-85.
 *
 * Granicni slucajevi (tests/Unit/Clinical/FdiToothCodeTest.php): 18 je posljednji stalni molar
 * (validan), 19 ne postoji; 48 validan, 49 ne postoji; 55 je posljednji mlijecni molar (validan),
 * 56 ne postoji jer mlijecna denticija ima samo 5 pozicija po kvadrantu.
 */
final readonly class FdiToothCode implements Stringable
{
    private function __construct(
        private int $quadrant,
        private int $position,
    ) {}

    public static function fromString(string $code): self
    {
        $trimmed = trim($code);

        if (! preg_match('/^\d{2}$/', $trimmed)) {
            throw InvalidFdiToothCodeException::forCode($code);
        }

        $quadrant = (int) $trimmed[0];
        $position = (int) $trimmed[1];

        $maxPosition = match (true) {
            $quadrant >= 1 && $quadrant <= 4 => 8,
            $quadrant >= 5 && $quadrant <= 8 => 5,
            default => null,
        };

        if ($maxPosition === null || $position < 1 || $position > $maxPosition) {
            throw InvalidFdiToothCodeException::forCode($code);
        }

        return new self($quadrant, $position);
    }

    public function value(): string
    {
        return sprintf('%d%d', $this->quadrant, $this->position);
    }

    public function dentition(): Dentition
    {
        return $this->quadrant <= 4 ? Dentition::Permanent : Dentition::Primary;
    }

    public function quadrant(): int
    {
        return $this->quadrant;
    }

    public function position(): int
    {
        return $this->position;
    }

    /**
     * Prednji zubi (sjekutici i ocnjaci, pozicije 1-3 u obje denticije) nemaju okluzalnu
     * povrsinu; postraniji (pretkutnjaci/kutnjaci, pozicije 4+) nemaju incizalnu — vidi
     * ToothSurface::allowedFor().
     */
    public function isAnterior(): bool
    {
        return $this->position <= 3;
    }

    public function isPosterior(): bool
    {
        return ! $this->isAnterior();
    }

    public function equals(self $other): bool
    {
        return $this->value() === $other->value();
    }

    public function __toString(): string
    {
        return $this->value();
    }
}
