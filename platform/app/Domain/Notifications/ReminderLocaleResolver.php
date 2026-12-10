<?php

declare(strict_types=1);

namespace App\Domain\Notifications;

use App\Domain\Directory\Languages\UiLocale;
use App\Models\Appointment;
use App\Models\PatientIdentity;

/**
 * Na kojem jeziku pacijent dobija podsjetnik.
 *
 * Redoslijed izvora — prvi pogodak pobjedjuje:
 *   1. `users.locale` pacijenta (eksplicitna preferenca onoga ko ce poruku procitati);
 *   2. drzava LOKACIJE termina (`locations.country_code`) — pacijent bez portalskog naloga nema
 *      nikakvu izjavljenu preferencu, a ordinacija koju je izabrao je najbolji dostupan signal;
 *   3. `app.locale` (sr).
 *
 * ZASTO NE `Accept-Language`/sesija (za razliku od App\Http\Middleware\SetUiLocale): podsjetnik
 * se salje iz schedulera, satima nakon sto je pacijent zatvorio browser — nema zahtjeva, nema
 * sesije. Zato ovaj resolver postoji odvojeno umjesto da se dijeli sa middleware-om.
 *
 * Napomena o granici prema ADR-0012: ovo je jezik INTERFEJSA/komunikacije prema pacijentu, NIJE
 * jezik usluge (`location_languages`/`provider_languages`). To sto ordinacija nudi uslugu na
 * njemackom ne znaci da podsjetnik ide na njemackom — njemacki nije ni u UiLocale skupu.
 */
final readonly class ReminderLocaleResolver
{
    /**
     * Drzava lokacije -> jezik podsjetnika, za pacijente bez portalskog naloga.
     *
     * Namjerno NIJE potpuna lista drzava: pokriva trziste na koje platforma cilja (BiH, Srbija,
     * Hrvatska, Crna Gora, Sjeverna Makedonija, Slovenija). Sve van toga pada na `app.locale`.
     * Crna Gora (ME) -> 'sr': crnogorski nema svoj UiLocale case (FR-011 definise tacno 6
     * jezika), a srpski je razumljiv i standardno se koristi u toj upotrebi.
     *
     * @var array<string, string>
     */
    private const array COUNTRY_TO_LOCALE = [
        'BA' => 'bs',
        'RS' => 'sr',
        'ME' => 'sr',
        'HR' => 'hr',
        'SI' => 'sl',
        'MK' => 'mk',
    ];

    /**
     * Jezik poruke bez termina (rodjendanska cestitka, ponuda sa liste cekanja, prepiska): isti
     * redoslijed kao za podsjetnik, samo sto je drzava biznisa izvor umjesto lokacije termina.
     */
    public function resolveFor(?PatientIdentity $patient, ?string $countryCode): string
    {
        $user = $patient?->user;

        if ($user !== null && $this->isSupported($user->locale)) {
            return $user->locale;
        }

        if (is_string($countryCode)) {
            $mapped = self::COUNTRY_TO_LOCALE[strtoupper(trim($countryCode))] ?? null;

            if ($mapped !== null) {
                return $mapped;
            }
        }

        $fallback = NotificationConfig::string('app.locale', 'bs');

        return $this->isSupported($fallback) ? $fallback : 'bs';
    }

    public function resolve(Appointment $appointment): string
    {
        // Relacije se dohvataju u varijablu pa se null provjerava eksplicitno — `?->` unutar `??`
        // ima isset() semantiku i nad NEUCITANOM Eloquent relacijom tiho preskace lazy load
        // (isti razlog kao u ReminderMessageComposer za timezone).
        $patient = $appointment->patientIdentity;
        $user = $patient?->user;

        if ($user !== null && $this->isSupported($user->locale)) {
            return $user->locale;
        }

        $location = $appointment->location;
        $countryCode = $location?->country_code;

        if (is_string($countryCode)) {
            $mapped = self::COUNTRY_TO_LOCALE[strtoupper(trim($countryCode))] ?? null;

            if ($mapped !== null) {
                return $mapped;
            }
        }

        $fallback = NotificationConfig::string('app.locale', 'bs');

        return $this->isSupported($fallback) ? $fallback : 'bs';
    }

    private function isSupported(?string $locale): bool
    {
        return $locale !== null && in_array($locale, UiLocale::values(), true);
    }
}
