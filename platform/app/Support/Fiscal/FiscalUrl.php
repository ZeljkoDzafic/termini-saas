<?php

declare(strict_types=1);

namespace App\Support\Fiscal;

use App\Support\Fiscal\Exceptions\FiscalConfigurationException;

/**
 * Validacija baznog URL-a uredjaja/clouda koji unosi administrator organizacije. Server zove taj
 * URL, pa se odbija ono sto ne moze biti uredjaj: ne-http(s) sema, kredencijali u URL-u (kljuc ide
 * iskljucivo kroz Bearer zaglavlje) i adrese metapodataka oblaka (link-local 169.254.0.0/16).
 */
final class FiscalUrl
{
    public static function normalize(string $url): string
    {
        $url = trim($url);
        $parts = parse_url($url);

        if ($parts === false || ! isset($parts['scheme'], $parts['host'])) {
            throw FiscalConfigurationException::invalid('base_url');
        }

        if (! in_array(strtolower($parts['scheme']), ['http', 'https'], true)) {
            throw FiscalConfigurationException::invalid('base_url');
        }

        if (isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
            throw FiscalConfigurationException::invalid('base_url');
        }

        $host = $parts['host'];

        if (preg_match('/^169\.254\./', $host) === 1 || strcasecmp($host, 'metadata.google.internal') === 0) {
            throw FiscalConfigurationException::invalid('base_url');
        }

        return rtrim($url, '/');
    }
}
