<?php

declare(strict_types=1);

namespace App\Domain\Scheduling;

use RuntimeException;

/**
 * T110 / spec.md US-02A: "istekla ili suspendovana licenca zaustavlja novi javni booking" —
 * bacen iz LicenseBookingGuard kad javni booking put (direktan ili indirektan) pokusa
 * potvrditi termin za pruzaoca sa expired/suspended licencom. Isti produktni razlog kao
 * App\Domain\Marketplace\ExpiredOrSuspendedLicenseException (publish tok), ali ovo je
 * Scheduling domen — booking transakcija, ne objava profila.
 */
final class InvalidLicenseForBookingException extends RuntimeException {}
