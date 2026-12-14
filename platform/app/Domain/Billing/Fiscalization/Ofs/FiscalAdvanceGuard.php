<?php

declare(strict_types=1);

namespace App\Domain\Billing\Fiscalization\Ofs;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\AppointmentDeposit;
use App\Models\Invoice;
use App\Models\Payment;

/**
 * Racuni koji nose AVANS (depozit pri rezervaciji, poklon bon, paket) se NE salju kroz OFS outbox.
 *
 * Paket `App\Support\Fiscal` ne implementira avansni racun (OFS `Advance`, `/api/invoices/final`), a po
 * Zakonu o fiskalizaciji RS (cl. 4 i 6) avans moze biti fiskalni promet u trenutku uplate [PROVJERA kod PURS-a
 * i poreskog savjetnika]. Slanje konacnog racuna na PUN iznos bez avansnog racuna bi bila pogresna prijava
 * prometa, pa takav racun ostaje na postojecem (fail-closed) toku dok se avansi ne implementiraju.
 *
 * Avans je: depozit vezan za racun (racun depozita ili racun na koji je depozit primijenjen) ili uplata
 * nacinom `voucher`/`package` (prihod se priznaje pri iskoristenju, uplata je bila ranije).
 */
final class FiscalAdvanceGuard
{
    public static function carriesAdvance(Invoice $invoice): bool
    {
        $deposit = AppointmentDeposit::withoutTenantScope()
            ->where('organization_id', $invoice->organization_id)
            ->where(fn ($q) => $q->where('invoice_id', $invoice->id)->orWhere('applied_invoice_id', $invoice->id))
            ->exists();

        if ($deposit) {
            return true;
        }

        return Payment::withoutTenantScope()
            ->where('organization_id', $invoice->organization_id)
            ->where('invoice_id', $invoice->id)
            ->where('status', PaymentStatus::Completed->value)
            ->whereIn('method', [PaymentMethod::Voucher->value, PaymentMethod::Package->value])
            ->exists();
    }
}
