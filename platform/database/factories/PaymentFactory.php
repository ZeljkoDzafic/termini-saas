<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Invoice;
use App\Models\Payment;

/**
 * Vidi PriceItemFactory za obrazlozenje zasto je ovo staticki builder preko `Model::create()`, ne
 * Laravel `Model::factory()` — repo nema `HasFactory` ni na jednom modelu i `app/Models/**` je
 * van dosega T1206.
 */
final class PaymentFactory
{
    /**
     * @param  array<string, mixed>  $overrides
     */
    public static function new(Invoice $invoice, array $overrides = []): Payment
    {
        return Payment::create([
            'organization_id' => $invoice->organization_id,
            'invoice_id' => $invoice->id,
            'amount' => '50.00',
            'currency' => $invoice->currency,
            'method' => PaymentMethod::Cash,
            'status' => PaymentStatus::Pending,
            ...$overrides,
        ]);
    }
}
