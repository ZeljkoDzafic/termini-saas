<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Marketing;

use Illuminate\Support\Facades\URL;

/**
 * Potpisan link za odjavu od marketinskih poruka biznisa (rodjendan, ponovni termin). Bez isteka jer stoji u
 * poruci koja se moze procitati kasnije; GET samo prikazuje stranicu, a pristanak se opoziva tek POST-om
 * (skeneri linkova ne smiju odjaviti nikoga). Link nosi identitet klijenta i biznis, nikad ime ni kontakt.
 */
final class MarketingOptOutLink
{
    public static function url(string $organizationId, string $patientIdentityId): string
    {
        return URL::signedRoute('marketing.optout', ['organization' => $organizationId, 'identity' => $patientIdentityId]);
    }

    /** Recenica sa linkom, na jeziku primaoca (fail-safe na bosanski ako prevod fali). */
    public static function line(string $organizationId, string $patientIdentityId, string $locale): string
    {
        $url = self::url($organizationId, $patientIdentityId);
        $text = trans('marketing.optout_line', ['url' => $url], $locale);

        if (! is_string($text) || str_starts_with($text, 'marketing.')) {
            $text = trans('marketing.optout_line', ['url' => $url], 'bs');
        }

        return is_string($text) ? $text : $url;
    }
}
