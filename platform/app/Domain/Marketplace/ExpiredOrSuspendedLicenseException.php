<?php

declare(strict_types=1);

namespace App\Domain\Marketplace;

use RuntimeException;

// DENTIST-PROFILES.md "Licenca": "Istekla ili suspendovana licenca automatski zaustavlja javni
// booking i zahtijeva odluku ordinacije/platforme" (`spec.md` US-02A acceptance).
final class ExpiredOrSuspendedLicenseException extends RuntimeException {}
