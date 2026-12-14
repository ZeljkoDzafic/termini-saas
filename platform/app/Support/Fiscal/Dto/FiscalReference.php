<?php

declare(strict_types=1);

namespace App\Support\Fiscal\Dto;

use Carbon\CarbonImmutable;

/**
 * Referenca na VEC FISKALIZOVAN racun (Copy, Refund): broj fiskalnog racuna koji je vratio
 * uredjaj (npr. XXXXXXXX-XXXXXXXX-138) i vrijeme njegove fiskalizacije (sdcDateTime). To NIJE
 * nas interni broj fakture — OFS polje `referentDocumentNumber` znaci broj fiskalnog racuna.
 */
final readonly class FiscalReference
{
    public function __construct(
        public string $fiscalNumber,
        public CarbonImmutable $fiscalizedAt,
    ) {}

    /** @return array{fiscal_number: string, fiscalized_at: string} */
    public function toArray(): array
    {
        return ['fiscal_number' => $this->fiscalNumber, 'fiscalized_at' => $this->fiscalizedAt->toIso8601String()];
    }

    /** @param  array<string, mixed>  $data */
    public static function fromArray(array $data): self
    {
        $number = $data['fiscal_number'] ?? '';
        $at = $data['fiscalized_at'] ?? 'now';

        return new self(is_string($number) ? $number : '', CarbonImmutable::parse(is_string($at) ? $at : 'now'));
    }
}
