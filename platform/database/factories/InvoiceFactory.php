<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use App\Models\Organization;
use App\Models\PatientIdentity;

/**
 * Vidi PriceItemFactory za obrazlozenje zasto je ovo staticki builder preko `Model::create()`, ne
 * Laravel `Model::factory()` — repo nema `HasFactory` ni na jednom modelu i `app/Models/**` je
 * van dosega T1206.
 */
final class InvoiceFactory
{
    /**
     * @param  array<string, mixed>  $overrides
     */
    public static function new(Organization $organization, PatientIdentity $patient, array $overrides = []): Invoice
    {
        return Invoice::create([
            'organization_id' => $organization->id,
            'patient_identity_id' => $patient->id,
            'appointment_id' => null,
            'status' => InvoiceStatus::Draft,
            'total_amount' => '0.00',
            'currency' => 'BAM',
            ...$overrides,
        ]);
    }
}
