<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public;

use App\Domain\BookingChannels\BookingLinkResolver;
use App\Domain\BookingChannels\BookingLinkService;
use Illuminate\Http\RedirectResponse;

/**
 * Kratki link /r/{code} (QR kod, vizit-karta, Instagram bio): belezi klik i vodi na stranicu
 * zakazivanja sa UTM oznakama. Nepoznat, ugasen ili link na nejavnu lokaciju daju isti 404.
 */
final class BookingLinkRedirectController
{
    public function __invoke(string $code, BookingLinkResolver $resolver): RedirectResponse
    {
        $resolved = $resolver->resolveAndRecordClick($code);
        abort_if($resolved === null, 404);

        $target = BookingLinkService::targetUrl($resolved['link'], $resolved['location']);
        abort_if($target === null, 404);

        return redirect()->to($target)->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer');
    }
}
