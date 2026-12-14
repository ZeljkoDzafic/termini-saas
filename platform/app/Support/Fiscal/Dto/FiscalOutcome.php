<?php

declare(strict_types=1);

namespace App\Support\Fiscal\Dto;

use App\Support\Fiscal\FiscalOutcomeStatus;
use Carbon\CarbonImmutable;

/**
 * Normalizovan ishod. NE nosi `journal` (OFS: stampa iz tog polja nije dozvoljena) ni tijelo
 * zahtjeva. Izgled racuna za stampu/PDF je iskljucivo `image` iz odgovora uredjaja.
 */
final readonly class FiscalOutcome
{
    /**
     * @param  list<array<string, mixed>>  $taxItems
     */
    public function __construct(
        public FiscalOutcomeStatus $status,
        public ?string $fiscalNumber = null,
        public ?string $counter = null,
        public ?CarbonImmutable $issuedAt = null,
        public ?string $totalAmount = null,
        public ?string $verificationUrl = null,
        public ?string $qrCode = null,
        public ?string $signature = null,
        public ?string $signedBy = null,
        public ?string $deviceSerial = null,
        public ?string $tin = null,
        public ?int $taxGroupRevision = null,
        public array $taxItems = [],
        public ?string $image = null,
        public ?string $imageFormat = null,
        public ?string $messages = null,
        /** Fiskalizacija uspjela, a stampa na uredjaju pala (OFS: polje invoiceResponse u gresci). */
        public bool $printError = false,
        /** Kratka klasa greske (nikad tekst odgovora). */
        public ?string $errorClass = null,
        public ?int $httpStatus = null,
    ) {}

    public function isFiscalized(): bool
    {
        return $this->status === FiscalOutcomeStatus::Fiscalized;
    }

    public static function rejected(string $errorClass, ?int $httpStatus = null): self
    {
        return new self(FiscalOutcomeStatus::Rejected, errorClass: $errorClass, httpStatus: $httpStatus);
    }

    public static function retry(string $errorClass, ?int $httpStatus = null): self
    {
        return new self(FiscalOutcomeStatus::Retry, errorClass: $errorClass, httpStatus: $httpStatus);
    }

    public static function unknown(string $errorClass, ?int $httpStatus = null): self
    {
        return new self(FiscalOutcomeStatus::Unknown, errorClass: $errorClass, httpStatus: $httpStatus);
    }
}
