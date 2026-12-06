<?php

declare(strict_types=1);

namespace App\Domain\Billing;

use App\Domain\Billing\Exceptions\InvalidPriceItemException;
use App\Enums\PriceType;
use App\Models\Organization;
use App\Models\PriceItem;
use InvalidArgumentException;

/**
 * T1206: `price_items.price_type` nosi compound DB CHECK (db/schema.sql sekcija 09):
 *   fixed               -> amount_min POSTAVLJEN i amount_max NULL
 *   range               -> oba POSTAVLJENA, amount_min <= amount_max
 *   estimate_after_exam -> CHECK ne postavlja dodatni uslov (oba mogu biti NULL ili postavljena);
 *                          namjena je "cijena se odredjuje nakon pregleda", pa servis ne zahtijeva
 *                          nista dodatno mimo onoga sto baza vec dozvoljava
 *
 * create() validira ISTU kombinaciju PRIJE upisa radi jasne poruke greske (fail fast) — DB CHECK
 * ostaje stvarna linija odbrane bez obzira na ovu provjeru (AGENTS.md pravilo 2: aplikacijska
 * provjera nikad nije zamjena za DB constraint); PriceItemServiceTest to dokazuje direktnim
 * upisom mimo servisa.
 */
final class PriceItemService
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(Organization $organization, array $attributes): PriceItem
    {
        $priceType = $this->resolvePriceType($attributes['price_type'] ?? null);
        $amountMin = $this->resolveAmount($attributes['amount_min'] ?? null);
        $amountMax = $this->resolveAmount($attributes['amount_max'] ?? null);

        $this->assertValidCombination($priceType, $amountMin, $amountMax);

        return PriceItem::create([
            ...$attributes,
            'organization_id' => $organization->id,
            'price_type' => $priceType,
            'amount_min' => $amountMin,
            'amount_max' => $amountMax,
        ]);
    }

    /**
     * PHPStan (max nivo) ne dozvoljava cast mixed -> string bez suzavanja tipa prvo — attributes
     * dolazi iz slobodnog array<string, mixed>, pa se ovdje eksplicitno provjerava umjesto
     * pretpostavlja da je pozivalac uvijek proslijedio string/enum.
     */
    private function resolvePriceType(mixed $value): PriceType
    {
        return match (true) {
            $value instanceof PriceType => $value,
            is_string($value) => PriceType::from($value),
            default => throw new InvalidArgumentException('price_type mora biti string ili PriceType instanca.'),
        };
    }

    /**
     * Isto obrazlozenje kao resolvePriceType() — suzava mixed na ?float PRIJE bilo kakvog casta,
     * umjesto da (float) baci na necem sto uopste nije numericko.
     */
    private function resolveAmount(mixed $value): ?float
    {
        return match (true) {
            $value === null => null,
            is_int($value) || is_float($value) => (float) $value,
            is_string($value) && is_numeric($value) => (float) $value,
            default => throw new InvalidArgumentException('amount_min/amount_max mora biti numericka vrijednost ili null.'),
        };
    }

    private function assertValidCombination(PriceType $priceType, ?float $amountMin, ?float $amountMax): void
    {
        $hasMin = $amountMin !== null;
        $hasMax = $amountMax !== null;

        $valid = match ($priceType) {
            PriceType::Fixed => $hasMin && ! $hasMax,
            PriceType::Range => $hasMin && $hasMax && $amountMin <= $amountMax,
            PriceType::EstimateAfterExam => true,
        };

        if (! $valid) {
            throw InvalidPriceItemException::forCombination($priceType, $amountMin, $amountMax);
        }
    }
}
