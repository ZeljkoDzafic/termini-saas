<?php

declare(strict_types=1);

namespace App\Support\Fiscal\Dto;

use Carbon\CarbonImmutable;

/**
 * Stanje uredjaja iz preflight-a (OFS: /api/attention + /api/status). `taxLabels` su JEDINE
 * dozvoljene poreske oznake (mapa oznaka => stopa u %, stopa je samo informativna).
 */
final readonly class DeviceStatus
{
    public const string PROBLEM_UNREACHABLE = 'unreachable';

    public const string PROBLEM_UNAUTHORIZED = 'unauthorized';

    public const string PROBLEM_SECURE_ELEMENT_MISSING = 'secure_element_missing';

    public const string PROBLEM_PIN_REQUIRED = 'pin_required';

    public const string PROBLEM_UNAVAILABLE = 'unavailable';

    public const string PROBLEM_NOT_AVAILABLE = 'not_available';

    /**
     * @param  list<string>  $gsc
     * @param  array<string, float|int|null>  $taxLabels
     */
    public function __construct(
        public ?string $problem,
        public array $gsc = [],
        public array $taxLabels = [],
        public ?int $taxGroupId = null,
        public ?CarbonImmutable $deviceTime = null,
        public ?string $deviceSerial = null,
        public ?string $lastInvoiceNumber = null,
        public ?string $softwareVersion = null,
    ) {}

    public function isReady(): bool
    {
        return $this->problem === null;
    }

    public function hasLabel(string $label): bool
    {
        return array_key_exists($label, $this->taxLabels);
    }

    public static function problem(string $problem): self
    {
        return new self($problem);
    }

    /** Sazetak za bazu/UI: nikad tajne. @return array<string, mixed> */
    public function toSnapshot(): array
    {
        return [
            'ready' => $this->isReady(),
            'problem' => $this->problem,
            'gsc' => $this->gsc,
            'tax_labels' => $this->taxLabels,
            'tax_group_id' => $this->taxGroupId,
            'device_serial' => $this->deviceSerial,
            'last_invoice_number' => $this->lastInvoiceNumber,
            'software_version' => $this->softwareVersion,
            'checked_at' => CarbonImmutable::now()->toIso8601String(),
        ];
    }
}
