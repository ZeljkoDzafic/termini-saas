<?php

declare(strict_types=1);

namespace App\Domain\Billing\Fiscalization\Ofs;

use App\Jobs\ProcessFiscalOutbox;
use App\Models\FiscalOutbox;
use App\Models\FiscalReceipt;
use App\Models\FiscalSetting;
use App\Models\Invoice;
use App\Support\Fiscal\Dto\FiscalReference;
use App\Support\Fiscal\Dto\FiscalRequest;
use App\Support\Fiscal\Exceptions\FiscalConfigurationException;
use App\Support\Fiscal\FiscalKind;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Upis u outbox (poziva se UNUTAR domenske transakcije) i dispecovanje posla (POSLIJE commit-a).
 * Ovdje nema HTTP poziva. Idempotentnost: `idempotency_key` je jedinstven, pa ponovni zahtjev za
 * isti dokument vraca postojeci red umjesto novog.
 */
final class FiscalOutboxService
{
    public function __construct(
        private readonly FiscalRouting $routing,
        private readonly InvoiceFiscalRequestBuilder $builder,
    ) {}

    public function settingFor(Invoice $invoice): ?FiscalSetting
    {
        return $this->routing->settingFor($invoice);
    }

    public function enqueueSale(Invoice $invoice, FiscalSetting $setting): FiscalOutbox
    {
        $kind = FiscalKind::Sale;

        if ($setting->training_mode) {
            if (! FiscalRouting::trainingAllowed()) {
                throw FiscalConfigurationException::invalid('training_mode');
            }

            $kind = FiscalKind::Training;
        }

        $key = $invoice->id.':'.$kind->value.':1';
        $existing = $this->find($invoice, $key);

        if ($existing instanceof FiscalOutbox) {
            return $this->nudge($existing);
        }

        $requestId = $this->newRequestId();

        return $this->insert($invoice, $kind, $key, $this->builder->build($invoice, $setting, $requestId, $kind));
    }

    public function enqueueRefund(Invoice $invoice, FiscalSetting $setting): FiscalOutbox
    {
        $key = $invoice->id.':refund:1';
        $existing = $this->find($invoice, $key);

        if ($existing instanceof FiscalOutbox) {
            return $this->nudge($existing);
        }

        [$sale, $receipt] = $this->saleAndReceipt($invoice);

        $request = new FiscalRequest(
            requestId: $this->newRequestId(),
            kind: FiscalKind::Refund,
            items: FiscalRequest::fromArray('x', $sale->payload)->items,
            payments: FiscalRequest::fromArray('x', $sale->payload)->payments,
            reference: $this->referenceOf($receipt),
            cashier: $setting->cashier,
        );

        return $this->insert($invoice, FiscalKind::Refund, $key, $request);
    }

    public function enqueueCopy(Invoice $invoice, FiscalSetting $setting): FiscalOutbox
    {
        [$sale, $receipt] = $this->saleAndReceipt($invoice);

        $count = FiscalOutbox::withoutTenantScope()
            ->where('organization_id', $invoice->organization_id)
            ->where('invoice_id', $invoice->id)
            ->where('kind', FiscalKind::Copy->value)
            ->count();

        $parsed = FiscalRequest::fromArray('x', $sale->payload);

        $request = new FiscalRequest(
            requestId: $this->newRequestId(),
            kind: FiscalKind::Copy,
            items: $parsed->items,
            payments: $parsed->payments,
            reference: $this->referenceOf($receipt),
            cashier: $setting->cashier,
        );

        return $this->insert($invoice, FiscalKind::Copy, $invoice->id.':copy:'.($count + 1), $request);
    }

    /** Dispecuje posao nakon commit-a transakcije u kojoj je red upisan. */
    public function dispatch(FiscalOutbox $entry): void
    {
        ProcessFiscalOutbox::dispatch($entry->id, $entry->organization_id)->afterCommit();
    }

    /** Rucni "pokusaj ponovo": failed/pending/needs_reconcile red postaje odmah dospio. */
    public function nudge(FiscalOutbox $entry): FiscalOutbox
    {
        if ($entry->status === FiscalOutbox::SENT) {
            return $entry;
        }

        $entry->forceFill([
            'status' => $entry->status === FiscalOutbox::FAILED ? FiscalOutbox::PENDING : $entry->status,
            'next_attempt_at' => CarbonImmutable::now(),
            'locked_until' => null,
            'last_error_class' => $entry->status === FiscalOutbox::FAILED ? null : $entry->last_error_class,
            // Rucni ponovni pokusaj resetuje brojac pokusaja slanja da `max_post_attempts` ne blokira odmah.
            'post_attempts' => $entry->status === FiscalOutbox::FAILED && $entry->post_attempts >= $this->maxPostAttempts() ? 0 : $entry->post_attempts,
        ])->save();

        return $entry;
    }

    public function maxPostAttempts(): int
    {
        $max = config('fiscalization.jurisdictions.ba-srp.outbox.max_post_attempts', 8);

        return is_numeric($max) ? max(1, (int) $max) : 8;
    }

    private function find(Invoice $invoice, string $key): ?FiscalOutbox
    {
        $found = FiscalOutbox::withoutTenantScope()
            ->where('organization_id', $invoice->organization_id)
            ->where('idempotency_key', $key)
            ->first();

        return $found instanceof FiscalOutbox ? $found : null;
    }

    private function insert(Invoice $invoice, FiscalKind $kind, string $key, FiscalRequest $request): FiscalOutbox
    {
        $entry = new FiscalOutbox([
            'organization_id' => $invoice->organization_id,
            'invoice_id' => $invoice->id,
            'kind' => $kind,
            'idempotency_key' => $key,
            'request_id' => $request->requestId,
            'status' => FiscalOutbox::PENDING,
            'payload' => $request->toArray(),
            'next_attempt_at' => CarbonImmutable::now(),
        ]);
        $entry->save();

        return $entry;
    }

    /**
     * @return array{0: FiscalOutbox, 1: FiscalReceipt}
     */
    private function saleAndReceipt(Invoice $invoice): array
    {
        $sale = FiscalOutbox::withoutTenantScope()
            ->where('organization_id', $invoice->organization_id)
            ->where('invoice_id', $invoice->id)
            ->where('kind', FiscalKind::Sale->value)
            ->where('status', FiscalOutbox::SENT)
            ->first();

        $receipt = $sale instanceof FiscalOutbox
            ? FiscalReceipt::withoutTenantScope()->where('organization_id', $invoice->organization_id)->where('outbox_id', $sale->id)->first()
            : null;

        if (! $sale instanceof FiscalOutbox || ! $receipt instanceof FiscalReceipt) {
            throw new RuntimeException('Faktura nema fiskalizovan racun na koji se refundacija/kopija moze pozvati.');
        }

        return [$sale, $receipt];
    }

    /** Referenca je broj FISKALNOG racuna (ne nas broj fakture) i vrijeme njegove fiskalizacije. */
    private function referenceOf(FiscalReceipt $receipt): FiscalReference
    {
        return new FiscalReference($receipt->fiscal_number, $receipt->issued_at ?? $receipt->created_at);
    }

    private function newRequestId(): string
    {
        return str_replace('-', '', (string) Str::uuid());
    }
}
