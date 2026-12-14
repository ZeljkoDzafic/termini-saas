<?php

declare(strict_types=1);

namespace App\Support\Fiscal\Dto;

use App\Support\Fiscal\Exceptions\FiscalConfigurationException;
use App\Support\Fiscal\FiscalTransport;
use SensitiveParameter;

/**
 * Sve sto adapter treba da dosegne uredjaj: transport, bazni URL, kljuc, serijski broj.
 * Kljuc je tajna: nikad u logu, izuzetku ni dump-u (__debugInfo/__serialize ga skrivaju).
 */
final readonly class FiscalProfile
{
    public function __construct(
        public string $jurisdiction,
        public FiscalTransport $transport,
        public string $baseUrl,
        #[SensitiveParameter] private string $apiKey,
        public ?string $serialNumber = null,
        public ?string $cashier = null,
        /** 'Slip' ili 'Invoice' (A4) — OFS receiptLayout. */
        public string $receiptLayout = 'Slip',
        /** Slip: Png|Pdf|Html; Invoice: Pdf|Html — OFS receiptImageFormat. */
        public string $imageFormat = 'Png',
        public int $timeoutSeconds = 15,
    ) {
        if (trim($baseUrl) === '') {
            throw FiscalConfigurationException::missing('base_url');
        }

        if ($apiKey === '') {
            throw FiscalConfigurationException::missing('api_key');
        }

        if ($transport === FiscalTransport::Cloud && ($serialNumber === null || trim($serialNumber) === '')) {
            throw FiscalConfigurationException::missing('serial_number');
        }
    }

    public function apiKey(): string
    {
        return $this->apiKey;
    }

    /** @return array<string, mixed> */
    public function __debugInfo(): array
    {
        return [
            'jurisdiction' => $this->jurisdiction,
            'transport' => $this->transport->value,
            'serialNumber' => $this->serialNumber,
            'apiKey' => '***',
        ];
    }

    /** @return array<string, mixed> */
    public function __serialize(): array
    {
        return $this->__debugInfo();
    }
}
