<?php

declare(strict_types=1);

namespace App\Domain\BookingChannels;

use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;

/**
 * QR kod kao SVG (vektor: ostar na izlogu i na A4 stampi). Sadrzaj je javni kratki link, nikad
 * podatak klijenta.
 */
final class BookingQrRenderer
{
    public function svg(string $url, bool $xmlHeader = false): ?string
    {
        $svg = (new QRCode(new QROptions([
            'outputBase64' => false,
            'svgAddXmlHeader' => $xmlHeader,
            'addQuietzone' => true,
        ])))->render($url);

        return is_string($svg) && $svg !== '' ? $svg : null;
    }
}
