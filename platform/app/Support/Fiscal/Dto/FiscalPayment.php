<?php

declare(strict_types=1);

namespace App\Support\Fiscal\Dto;

use App\Support\Fiscal\FiscalPaymentType;

final readonly class FiscalPayment
{
    public function __construct(
        public FiscalPaymentType $type,
        /** Decimalni string, 2 decimale. */
        public string $amount,
    ) {}

    /** @return array{type: string, amount: string} */
    public function toArray(): array
    {
        return ['type' => $this->type->value, 'amount' => $this->amount];
    }

    /** @param  array<string, mixed>  $data */
    public static function fromArray(array $data): self
    {
        $type = FiscalPaymentType::tryFrom(is_string($data['type'] ?? null) ? $data['type'] : '') ?? FiscalPaymentType::Other;
        $amount = $data['amount'] ?? '0.00';

        return new self($type, is_string($amount) || is_int($amount) || is_float($amount) ? (string) $amount : '0.00');
    }
}
