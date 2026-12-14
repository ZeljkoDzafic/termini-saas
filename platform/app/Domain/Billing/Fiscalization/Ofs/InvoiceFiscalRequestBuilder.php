<?php

declare(strict_types=1);

namespace App\Domain\Billing\Fiscalization\Ofs;

use App\Enums\PaymentStatus;
use App\Models\FiscalSetting;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\Payment;
use App\Models\PriceItem;
use App\Support\Fiscal\Dto\FiscalItem;
use App\Support\Fiscal\Dto\FiscalPayment;
use App\Support\Fiscal\Dto\FiscalReference;
use App\Support\Fiscal\Dto\FiscalRequest;
use App\Support\Fiscal\FiscalKind;
use App\Support\Fiscal\FiscalPaymentType;

/**
 * Pravi neutralni FiscalRequest iz fakture. Na racun idu SAMO naziv usluge (iz kataloga, ne iz
 * naziva stavke cjenovnika), kod, kolicina, iznos, oznaka i nacini placanja. Nista o klijentu,
 * terminu, dijagnozi ili kartonu: faktura se cita iskljucivo preko stavki i uplata.
 */
final class InvoiceFiscalRequestBuilder
{
    public function __construct(private readonly FiscalItemCodes $codes) {}

    public function build(
        Invoice $invoice,
        FiscalSetting $setting,
        string $requestId,
        FiscalKind $kind,
        ?FiscalReference $reference = null,
    ): FiscalRequest {
        return new FiscalRequest(
            requestId: $requestId,
            kind: $kind,
            items: $this->items($invoice),
            payments: $this->payments($invoice),
            reference: $reference,
            cashier: $setting->cashier,
        );
    }

    /**
     * @return list<FiscalItem>
     */
    private function items(Invoice $invoice): array
    {
        $organizationId = $invoice->organization_id;
        $lines = InvoiceLine::withoutTenantScope()
            ->where('organization_id', $organizationId)
            ->where('invoice_id', $invoice->id)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        $items = [];
        $sum = '0.00';

        foreach ($lines as $line) {
            $priceItem = PriceItem::withoutTenantScope()
                ->where('organization_id', $organizationId)
                ->whereKey($line->price_item_id)
                ->first();
            $priceItem = $priceItem instanceof PriceItem ? $priceItem : null;

            $code = $this->codes->forPriceItem($organizationId, $line->price_item_id);
            $total = bcmul((string) $line->unit_amount, (string) $line->quantity, 2);
            $sum = bcadd($sum, $total, 2);

            $items[] = new FiscalItem(
                name: $this->codes->nameFor($organizationId, $priceItem, $code),
                code: $code->code(),
                quantity: number_format((float) $line->quantity, 3, '.', ''),
                unitPrice: number_format((float) $line->unit_amount, 2, '.', ''),
                totalAmount: $total,
                taxLabel: $code->tax_label,
            );
        }

        $invoiceTotal = number_format((float) $invoice->total_amount, 2, '.', '');

        // Racun bez stavki (stariji racuni) ili sa stavkama koje ne daju ukupan iznos: jedna
        // genericka stavka sa ukupnim iznosom. Fiskalni racun mora odgovarati naplacenom iznosu.
        if ($items === [] || bccomp($sum, $invoiceTotal, 2) !== 0) {
            $code = $this->codes->forPriceItem($organizationId, null);

            return [new FiscalItem(
                name: $this->codes->nameFor($organizationId, null, $code),
                code: $code->code(),
                quantity: '1.000',
                unitPrice: $invoiceTotal,
                totalAmount: $invoiceTotal,
                taxLabel: $code->tax_label,
            )];
        }

        return $items;
    }

    /**
     * Zavrsene uplate grupisane po nacinu placanja.
     *
     * @return list<FiscalPayment>
     */
    private function payments(Invoice $invoice): array
    {
        $byType = [];

        $payments = Payment::withoutTenantScope()
            ->where('organization_id', $invoice->organization_id)
            ->where('invoice_id', $invoice->id)
            ->where('status', PaymentStatus::Completed->value)
            ->get();

        foreach ($payments as $payment) {
            $type = FiscalPaymentMapper::map($payment->method);
            $byType[$type->value] = bcadd($byType[$type->value] ?? '0.00', number_format((float) $payment->amount, 2, '.', ''), 2);
        }

        $result = [];
        foreach ($byType as $type => $amount) {
            $result[] = new FiscalPayment(FiscalPaymentType::from($type), $amount);
        }

        return $result;
    }
}
