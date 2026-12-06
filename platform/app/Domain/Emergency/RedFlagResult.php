<?php

declare(strict_types=1);

namespace App\Domain\Emergency;

/**
 * Rezultat RedFlagEvaluator-a. `reasonCode` je interni identifikator pravila koje je okinulo
 * (za audit/analitiku), NIKAD slobodan tekst simptoma pacijenta (docs/TESTING.md "Privatnost —
 * negativni testovi": aplikacioni log ne smije sadrzavati opis simptoma).
 */
final readonly class RedFlagResult
{
    private function __construct(
        public bool $isRedFlag,
        public ?string $reasonCode,
    ) {}

    public static function triggered(string $reasonCode): self
    {
        return new self(true, $reasonCode);
    }

    public static function clear(): self
    {
        return new self(false, null);
    }
}
