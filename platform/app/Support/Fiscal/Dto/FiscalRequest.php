<?php

declare(strict_types=1);

namespace App\Support\Fiscal\Dto;

use App\Support\Fiscal\FiscalKind;
use InvalidArgumentException;

/**
 * Nas neutralni model zahtjeva — jezgro ne zna za `invoiceRequest` ni ijedan protokol. Ne nosi
 * nikakav podatak o pacijentu: samo nazivi usluga, kodovi, iznosi i nacini placanja.
 */
final readonly class FiscalRequest
{
    /**
     * @param  list<FiscalItem>  $items
     * @param  list<FiscalPayment>  $payments
     */
    public function __construct(
        /** Kljuc idempotentnosti prema uredjaju (OFS RequestId: 32 alfanumericka znaka). */
        public string $requestId,
        public FiscalKind $kind,
        public array $items,
        public array $payments,
        public ?FiscalReference $reference = null,
        public ?string $cashier = null,
    ) {
        if ($kind->needsReference() && $reference === null) {
            throw new InvalidArgumentException('Refund i Copy zahtijevaju referencu na fiskalizovan racun.');
        }
    }

    public function itemsTotal(): string
    {
        return array_reduce($this->items, fn (string $sum, FiscalItem $i): string => bcadd($sum, $i->totalAmount, 2), '0.00');
    }

    public function paymentsTotal(): string
    {
        return array_reduce($this->payments, fn (string $sum, FiscalPayment $p): string => bcadd($sum, $p->amount, 2), '0.00');
    }

    /** Sadrzaj za outbox (bez requestId, koji je zasebna kolona). @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'kind' => $this->kind->value,
            'items' => array_map(fn (FiscalItem $i): array => $i->toArray(), $this->items),
            'payments' => array_map(fn (FiscalPayment $p): array => $p->toArray(), $this->payments),
            'reference' => $this->reference?->toArray(),
            'cashier' => $this->cashier,
        ];
    }

    /** @param  array<string, mixed>  $data */
    public static function fromArray(string $requestId, array $data): self
    {
        $items = [];
        foreach (is_array($data['items'] ?? null) ? $data['items'] : [] as $item) {
            if (is_array($item)) {
                /** @var array<string, mixed> $item */
                $items[] = FiscalItem::fromArray($item);
            }
        }

        $payments = [];
        foreach (is_array($data['payments'] ?? null) ? $data['payments'] : [] as $payment) {
            if (is_array($payment)) {
                /** @var array<string, mixed> $payment */
                $payments[] = FiscalPayment::fromArray($payment);
            }
        }

        $reference = $data['reference'] ?? null;
        /** @var array<string, mixed>|null $reference */
        $reference = is_array($reference) ? $reference : null;

        return new self(
            requestId: $requestId,
            kind: FiscalKind::from(is_string($data['kind'] ?? null) ? $data['kind'] : 'sale'),
            items: $items,
            payments: $payments,
            reference: $reference !== null ? FiscalReference::fromArray($reference) : null,
            cashier: is_string($data['cashier'] ?? null) ? $data['cashier'] : null,
        );
    }
}
