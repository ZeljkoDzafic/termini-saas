<?php

declare(strict_types=1);

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Hook za Billing: klijent je unovcio bodove lojalnosti. CRM samo skida bodove; popust ili
 * besplatnu uslugu primjenjuje onaj ko slusa ovaj event (paralelna grana za planove/bonove).
 */
final class LoyaltyPointsRedeemed
{
    use Dispatchable;

    public function __construct(
        public readonly string $organizationId,
        public readonly string $patientIdentityId,
        public readonly int $points,
        public readonly string $ledgerEntryId,
    ) {}
}
