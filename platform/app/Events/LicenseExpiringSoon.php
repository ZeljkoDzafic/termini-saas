<?php

declare(strict_types=1);

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * T110: emitovan kad `licenses:notify-expiring` upise notification_log red za licencu koja
 * istice unutar konfigurabilnog prozora (config/licenses.php). Nosi SAMO identifikatore i datum
 * isteka — nikakav sadrzaj poruke ni licencne podatke (AGENTS.md pravilo 7). Stvarni SMS/email
 * dispatch (T306/T1204) bi slusao ovaj event kad provajder bude izabran.
 */
final class LicenseExpiringSoon
{
    use Dispatchable;

    public function __construct(
        public readonly string $providerLicenseId,
        public readonly string $organizationId,
        public readonly string $expiresOn,
    ) {}
}
