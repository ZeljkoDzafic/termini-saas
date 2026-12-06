<?php

declare(strict_types=1);

namespace App\Domain\Billing\Fiscalization;

use App\Domain\Billing\Exceptions\FiscalJurisdictionNotConfiguredException;
use App\Enums\FiscalJurisdiction;

/**
 * Ucitana i provjerena konfiguracija jedne fiskalne jurisdikcije iz `config/fiscalization.php`.
 *
 * Postoji da bi svaki adapter imao ISTU, fail-closed provjeru: nema `enabled` flaga ili nema
 * endpointa -> FiscalJurisdictionNotConfiguredException, nikad tihi fallback na lokalnu referencu.
 * Vrijednosti dolaze iz env() kroz config (nikad direktno env() u kodu domena — inace `php artisan
 * config:cache` u produkciji vrati NULL).
 */
final readonly class FiscalizationSettings
{
    /**
     * @param  array<string, mixed>  $raw
     */
    private function __construct(
        public FiscalJurisdiction $jurisdiction,
        public string $endpoint,
        public int $timeoutSeconds,
        private array $raw,
    ) {}

    /**
     * @throws FiscalJurisdictionNotConfiguredException
     */
    public static function load(FiscalJurisdiction $jurisdiction): self
    {
        $config = config('fiscalization.jurisdictions.'.$jurisdiction->value);

        if (! is_array($config)) {
            throw FiscalJurisdictionNotConfiguredException::missingSetting($jurisdiction, 'enabled');
        }

        /** @var array<string, mixed> $config */
        if (($config['enabled'] ?? false) !== true) {
            throw FiscalJurisdictionNotConfiguredException::disabled($jurisdiction);
        }

        $endpoint = $config['endpoint'] ?? null;

        if (! is_string($endpoint) || trim($endpoint) === '') {
            throw FiscalJurisdictionNotConfiguredException::missingSetting($jurisdiction, 'endpoint');
        }

        $timeout = $config['timeout_seconds'] ?? null;

        return new self(
            jurisdiction: $jurisdiction,
            endpoint: rtrim(trim($endpoint), '/'),
            timeoutSeconds: is_numeric($timeout) ? max(1, (int) $timeout) : 10,
            raw: $config,
        );
    }

    /**
     * Obavezan parametar — fali li, fiskalizacija pada (fail-closed), jer bi racun poslan bez
     * identifikatora uredjaja/obveznika bio ili odbijen ili prijavljen na pogresnog obveznika.
     *
     * @throws FiscalJurisdictionNotConfiguredException
     */
    public function required(string $key): string
    {
        $value = $this->raw[$key] ?? null;

        if (! is_string($value) && ! is_int($value)) {
            throw FiscalJurisdictionNotConfiguredException::missingSetting($this->jurisdiction, $key);
        }

        $value = trim((string) $value);

        if ($value === '') {
            throw FiscalJurisdictionNotConfiguredException::missingSetting($this->jurisdiction, $key);
        }

        return $value;
    }

    public function optional(string $key): ?string
    {
        $value = $this->raw[$key] ?? null;

        if (! is_string($value) && ! is_int($value)) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
