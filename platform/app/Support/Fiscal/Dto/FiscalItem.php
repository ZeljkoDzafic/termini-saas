<?php

declare(strict_types=1);

namespace App\Support\Fiscal\Dto;

/**
 * Stavka racuna. `name` je neutralan naziv usluge (nikad dijagnoza), `code` stabilan numericki
 * identifikator (OFS GTIN 8-14 znakova), `taxLabel` oznaka kakva postoji u statusu uredjaja
 * (null = nije odabrana; adapter tada odbija racun, nema zadane oznake).
 * Iznosi su decimalni stringovi: `unitPrice` i `totalAmount` sa PDV-om (2 decimale), `quantity` 3.
 */
final readonly class FiscalItem
{
    public function __construct(
        public string $name,
        public string $code,
        public string $quantity,
        public string $unitPrice,
        public string $totalAmount,
        public ?string $taxLabel = null,
    ) {}

    /** @return array{name: string, code: string, quantity: string, unit_price: string, total_amount: string, tax_label: string|null} */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'code' => $this->code,
            'quantity' => $this->quantity,
            'unit_price' => $this->unitPrice,
            'total_amount' => $this->totalAmount,
            'tax_label' => $this->taxLabel,
        ];
    }

    /** @param  array<string, mixed>  $data */
    public static function fromArray(array $data): self
    {
        return new self(
            name: self::str($data, 'name'),
            code: self::str($data, 'code'),
            quantity: self::str($data, 'quantity'),
            unitPrice: self::str($data, 'unit_price'),
            totalAmount: self::str($data, 'total_amount'),
            taxLabel: is_string($data['tax_label'] ?? null) ? $data['tax_label'] : null,
        );
    }

    /** @param  array<string, mixed>  $data */
    private static function str(array $data, string $key): string
    {
        $value = $data[$key] ?? null;

        return is_string($value) || is_int($value) || is_float($value) ? (string) $value : '';
    }
}
