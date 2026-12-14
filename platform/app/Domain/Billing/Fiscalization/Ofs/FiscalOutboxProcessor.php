<?php

declare(strict_types=1);

namespace App\Domain\Billing\Fiscalization\Ofs;

use App\Domain\Billing\FiscalPayload;
use App\Enums\FiscalJurisdiction;
use App\Enums\InvoiceStatus;
use App\Models\FiscalOutbox;
use App\Models\FiscalReceipt;
use App\Models\FiscalSetting;
use App\Models\Invoice;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use App\Support\Fiscal\Dto\DeviceStatus;
use App\Support\Fiscal\Dto\FiscalItem;
use App\Support\Fiscal\Dto\FiscalOutcome;
use App\Support\Fiscal\Dto\FiscalProfile;
use App\Support\Fiscal\Dto\FiscalRequest;
use App\Support\Fiscal\Exceptions\FiscalConfigurationException;
use App\Support\Fiscal\Exceptions\FiscalNotAvailableException;
use App\Support\Fiscal\FiscalAdapter;
use App\Support\Fiscal\FiscalAdapters;
use App\Support\Fiscal\FiscalKind;
use App\Support\Fiscal\FiscalOutcomeStatus;
use App\Support\Fiscal\Ofs\OfsRsFiscalAdapter;
use App\Support\Tenancy\RunsInOrganization;
use Carbon\CarbonImmutable;

/**
 * Obrada jednog reda outbox-a u TRI koraka, tako da HTTP poziv NIKAD nije unutar DB transakcije:
 *  1. claim (kratka transakcija): zakljucaj red, uzmi najam (`locked_until`), povecaj `attempts`;
 *  2. preflight + (po potrebi) provjera ishoda + slanje — bez transakcije; prije slanja se u
 *     zasebnoj transakciji upisuje `post_attempts`/`posted_at` (ako proces padne usred POST-a, red
 *     ostaje oznacen kao "mozda poslat" i sljedeci pokusaj PRVO provjerava RequestId);
 *  3. settle (kratka transakcija): upis racuna / statusa / backoff-a.
 *
 * `posted_at` je upisan od trenutka slanja i brise se samo kad je ishod "sigurno nije fiskalizovano"
 * (4xx/5xx bez invoiceResponse, uredjaj nedostupan); dok je postavljen, svaki novi pokusaj prvo
 * provjerava RequestId.
 *
 * Pravila: nikad ponovno slanje bez provjere kad je prethodno slanje moglo stici do uredjaja;
 * greska sadrzaja ne ponavlja se automatski; ako je prozor provjere (OFS pamti 100 RequestId)
 * istekao a provjera je prazna, red ostaje `needs_reconcile` za ljudsku provjeru.
 */
final class FiscalOutboxProcessor
{
    public function __construct(
        private readonly RunsInOrganization $runner,
        private readonly FiscalAdapters $adapters,
        private readonly FiscalProfileFactory $profiles,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @return string|null status reda nakon obrade; null ako red nije bio dospio/zakljucan
     */
    public function process(string $outboxId, string $organizationId, bool $force = false): ?string
    {
        /** @var array{entry: FiscalOutbox, setting: FiscalSetting}|null $claim */
        $claim = $this->runner->run($organizationId, fn (): ?array => $this->claim($outboxId, $organizationId, $force));

        if ($claim === null) {
            return null;
        }

        $entry = $claim['entry'];
        $setting = $claim['setting'];

        if (! FiscalRouting::globallyEnabled()) {
            return $this->defer($entry, 'disabled');
        }

        try {
            $profile = $this->profiles->make($setting);
            $adapter = $this->adapters->for($setting->jurisdiction);
        } catch (FiscalConfigurationException) {
            return $this->defer($entry, 'config_invalid');
        } catch (FiscalNotAvailableException) {
            return $this->defer($entry, 'not_available');
        }

        $status = $adapter->attention($profile);
        $this->runner->run($organizationId, function () use ($setting, $status): void {
            FiscalSetting::withoutTenantScope()->whereKey($setting->id)->update(['device_state' => $status->toSnapshot()]);
        });

        if (! $status->isReady()) {
            return $this->defer($entry, $status->problem ?? DeviceStatus::PROBLEM_UNAVAILABLE);
        }

        $window = $this->windowMinutes();

        if ($entry->posted_at !== null) {
            // Prethodno slanje je moglo stici do uredjaja (ishod nepoznat ili proces pao usred
            // POST-a): prvo provjera po RequestId.
            $found = $adapter->reconcile($entry->request_id, $profile);

            if ($found instanceof FiscalOutcome) {
                if ($found->isFiscalized()) {
                    return $this->settle($entry, $found);
                }

                return $this->settleStatus($entry, FiscalOutbox::NEEDS_RECONCILE, $found->errorClass ?? 'lookup_inconclusive', $this->after($this->minWaitSeconds()));
            }

            $posted = $entry->posted_at;

            if ($posted !== null && $posted->addMinutes($window)->isPast()) {
                // OFS pamti samo poslednjih 100 zahtjeva: prazna provjera vise nista ne dokazuje.
                return $this->settleStatus($entry, FiscalOutbox::NEEDS_RECONCILE, 'reconcile_window_expired', null);
            }
        }

        $this->runner->run($organizationId, function () use ($entry): void {
            FiscalOutbox::withoutTenantScope()->whereKey($entry->id)->update([
                'post_attempts' => $entry->post_attempts + 1,
                'posted_at' => CarbonImmutable::now(),
            ]);
        });
        $entry->post_attempts++;

        $outcome = $this->send($adapter, $profile, $entry, $setting);

        return $this->settle($entry, $outcome);
    }

    /**
     * Obradi sve dospjele redove organizacije.
     *
     * @return int broj obradjenih redova
     */
    public function processDue(string $organizationId, ?string $onlyStatus = null, bool $force = false): int
    {
        /** @var list<string> $ids */
        $ids = $this->runner->run($organizationId, function () use ($organizationId, $onlyStatus, $force): array {
            $query = FiscalOutbox::withoutTenantScope()
                ->where('organization_id', $organizationId)
                ->whereIn('status', $onlyStatus !== null ? [$onlyStatus] : [FiscalOutbox::PENDING, FiscalOutbox::NEEDS_RECONCILE])
                ->orderBy('created_at');

            if (! $force) {
                $query->where(fn ($q) => $q->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', CarbonImmutable::now()));
            }

            return array_values(array_map('strval', $query->pluck('id')->all()));
        });

        $done = 0;

        foreach ($ids as $id) {
            if ($this->process($id, $organizationId, $force) !== null) {
                $done++;
            }
        }

        return $done;
    }

    /**
     * @return array{entry: FiscalOutbox, setting: FiscalSetting}|null
     */
    private function claim(string $outboxId, string $organizationId, bool $force): ?array
    {
        $entry = FiscalOutbox::withoutTenantScope()
            ->where('organization_id', $organizationId)
            ->whereKey($outboxId)
            ->lockForUpdate()
            ->first();

        if (! $entry instanceof FiscalOutbox || ! in_array($entry->status, [FiscalOutbox::PENDING, FiscalOutbox::NEEDS_RECONCILE], true)) {
            return null;
        }

        $now = CarbonImmutable::now();

        if ($entry->locked_until !== null && $entry->locked_until->isFuture()) {
            return null;
        }

        if (! $force && $entry->next_attempt_at !== null && $entry->next_attempt_at->isFuture()) {
            return null;
        }

        $setting = FiscalSetting::withoutTenantScope()->where('organization_id', $organizationId)->first();

        if (! $setting instanceof FiscalSetting) {
            return null;
        }

        $lease = config('fiscalization.jurisdictions.ba-srp.outbox.lease_seconds', 120);

        $entry->forceFill([
            'attempts' => $entry->attempts + 1,
            'last_attempt_at' => $now,
            'locked_until' => $now->addSeconds(is_numeric($lease) ? (int) $lease : 120),
        ])->save();

        return ['entry' => $entry, 'setting' => $setting];
    }

    private function send(FiscalAdapter $adapter, FiscalProfile $profile, FiscalOutbox $entry, FiscalSetting $setting): FiscalOutcome
    {
        $request = FiscalRequest::fromArray($entry->request_id, $entry->payload);

        // Poreska oznaka: prepis po usluzi ako postoji, inace zadana oznaka organizacije; nikad iz koda.
        $default = $setting->default_tax_label;
        $items = array_map(
            fn (FiscalItem $i): FiscalItem => $i->taxLabel !== null && $i->taxLabel !== '' || $default === null || $default === ''
                ? $i
                : new FiscalItem($i->name, $i->code, $i->quantity, $i->unitPrice, $i->totalAmount, $default),
            $request->items,
        );

        $request = new FiscalRequest($request->requestId, $request->kind, $items, $request->payments, $request->reference, $request->cashier);

        return match ($request->kind) {
            FiscalKind::Sale, FiscalKind::Training => $adapter->issue($request, $profile),
            FiscalKind::Refund => $adapter->refund($request, $profile),
            FiscalKind::Copy => $adapter->copy($request, $profile),
        };
    }

    private function settle(FiscalOutbox $entry, FiscalOutcome $outcome): string
    {
        return match ($outcome->status) {
            FiscalOutcomeStatus::Fiscalized => $this->settleFiscalized($entry, $outcome),
            // Rejected i Retry su ishodi "sigurno nije fiskalizovano" (greska prije fiskalizacije):
            // posted_at se brise pa sljedeci pokusaj ne trazi provjeru ishoda.
            FiscalOutcomeStatus::Rejected => $this->settleStatus($entry, FiscalOutbox::FAILED, $outcome->errorClass ?? 'rejected', null, true),
            FiscalOutcomeStatus::Unknown => $this->settleStatus($entry, FiscalOutbox::NEEDS_RECONCILE, $outcome->errorClass ?? 'unknown', $this->after($this->minWaitSeconds())),
            FiscalOutcomeStatus::Retry => $entry->post_attempts >= $this->maxPostAttempts()
                ? $this->settleStatus($entry, FiscalOutbox::FAILED, 'max_attempts', null, true)
                : $this->settleStatus($entry, FiscalOutbox::PENDING, $outcome->errorClass ?? 'retry', $this->after($this->backoff($entry->post_attempts, false)), true),
        };
    }

    private function settleFiscalized(FiscalOutbox $entry, FiscalOutcome $outcome): string
    {
        $this->runner->run($entry->organization_id, function () use ($entry, $outcome): void {
            $locked = FiscalOutbox::withoutTenantScope()->where('organization_id', $entry->organization_id)->whereKey($entry->id)->lockForUpdate()->first();

            if (! $locked instanceof FiscalOutbox || $locked->status === FiscalOutbox::SENT) {
                return;
            }

            $referenceNumber = null;
            $referenceAt = null;
            $reference = FiscalRequest::fromArray($locked->request_id, $locked->payload)->reference;

            if ($reference !== null) {
                $referenceNumber = $reference->fiscalNumber;
                $referenceAt = $reference->fiscalizedAt;
            }

            FiscalReceipt::withoutTenantScope()->firstOrCreate(
                ['organization_id' => $locked->organization_id, 'outbox_id' => $locked->id],
                [
                    'invoice_id' => $locked->invoice_id,
                    'jurisdiction' => FiscalJurisdiction::BosniaSrpska->value,
                    'kind' => $locked->kind,
                    'request_id' => $locked->request_id,
                    'fiscal_number' => (string) $outcome->fiscalNumber,
                    'counter' => $outcome->counter,
                    'total_amount' => $outcome->totalAmount,
                    'issued_at' => $outcome->issuedAt,
                    'verification_url' => $outcome->verificationUrl,
                    'qr_code' => $outcome->qrCode,
                    'signature' => $outcome->signature,
                    'signed_by' => $outcome->signedBy,
                    'device_serial' => $outcome->deviceSerial,
                    'tin' => $outcome->tin,
                    'tax_group_revision' => $outcome->taxGroupRevision,
                    'tax_items' => $outcome->taxItems,
                    'messages' => $outcome->messages,
                    'image_format' => $outcome->imageFormat,
                    'image' => $outcome->image,
                    'print_error' => $outcome->printError,
                    'referent_number' => $referenceNumber,
                    'referent_at' => $referenceAt,
                ],
            );

            $locked->forceFill([
                'status' => FiscalOutbox::SENT,
                'sent_at' => CarbonImmutable::now(),
                'locked_until' => null,
                'next_attempt_at' => null,
                'last_error_class' => null,
            ])->save();

            if ($locked->kind === FiscalKind::Sale) {
                $this->markInvoiceFiscalized($locked, $outcome);
            }

            $this->audit($locked, 'fiscal.receipt_issued', 'success', ['fiscal_number' => $outcome->fiscalNumber, 'print_error' => $outcome->printError]);
        });

        return FiscalOutbox::SENT;
    }

    private function markInvoiceFiscalized(FiscalOutbox $entry, FiscalOutcome $outcome): void
    {
        $invoice = Invoice::withoutTenantScope()
            ->where('organization_id', $entry->organization_id)
            ->whereKey($entry->invoice_id)
            ->lockForUpdate()
            ->first();

        if (! $invoice instanceof Invoice) {
            return;
        }

        $payload = FiscalPayload::fromArray(array_filter([
            'jurisdiction' => FiscalJurisdiction::BosniaSrpska->value,
            'adapter' => OfsRsFiscalAdapter::class,
            'invoice_id' => $invoice->id,
            'total_amount' => $outcome->totalAmount,
            'currency' => $invoice->currency,
            'receipt_number' => $outcome->fiscalNumber,
            'device_serial' => $outcome->deviceSerial,
            'tin' => $outcome->tin,
            'counter' => $outcome->counter,
            'signature' => $outcome->signature,
            'verification_url' => $outcome->verificationUrl,
            'sdc_datetime' => $outcome->issuedAt?->toIso8601String(),
        ], fn ($v): bool => $v !== null));

        $attributes = [
            'fiscal_receipt_number' => $outcome->fiscalNumber,
            'fiscal_jurisdiction' => FiscalJurisdiction::BosniaSrpska,
            'fiscalized_at' => $outcome->issuedAt ?? CarbonImmutable::now(),
            'fiscal_payload' => $payload->toArray(),
        ];

        // Fail-closed "required": racun je placen/izdat tek kad je fiskalizovan.
        if (in_array($invoice->status, [InvoiceStatus::Issued, InvoiceStatus::Overdue], true)) {
            $attributes['status'] = InvoiceStatus::Paid;
        }

        $invoice->forceFill($attributes)->save();
    }

    private function defer(FiscalOutbox $entry, string $errorClass): string
    {
        $seconds = $this->backoff($entry->attempts, true);

        // Odgoda prije slanja ne trosi pokusaje slanja; vraca se i dosadasnji status (needs_reconcile ostaje).
        return $this->settleStatus($entry, $entry->status, $errorClass, $this->after($seconds));
    }

    private function settleStatus(FiscalOutbox $entry, string $status, string $errorClass, ?CarbonImmutable $next, bool $clearPosted = false): string
    {
        $this->runner->run($entry->organization_id, function () use ($entry, $status, $errorClass, $next, $clearPosted): void {
            $locked = FiscalOutbox::withoutTenantScope()->where('organization_id', $entry->organization_id)->whereKey($entry->id)->lockForUpdate()->first();

            if (! $locked instanceof FiscalOutbox || $locked->status === FiscalOutbox::SENT) {
                return;
            }

            $locked->forceFill([
                'status' => $status,
                'last_error_class' => $errorClass,
                'next_attempt_at' => $next,
                'locked_until' => null,
                'posted_at' => $clearPosted ? null : $locked->posted_at,
            ])->save();

            if ($status === FiscalOutbox::FAILED || $status === FiscalOutbox::NEEDS_RECONCILE) {
                $this->audit($locked, 'fiscal.attempt_not_completed', 'failure', ['status' => $status, 'error_class' => $errorClass]);
            }
        });

        return $status;
    }

    /**
     * @param  array<string, scalar|null>  $context
     */
    private function audit(FiscalOutbox $entry, string $action, string $result, array $context): void
    {
        $this->audit->record(new AuditEvent(
            action: $action,
            resourceType: 'fiscal_outbox',
            resourceId: $entry->id,
            patientIdentityId: null,
            purpose: 'billing',
            consentGrantId: null,
            result: $result,
            // Bez podataka o klijentu i bez sadrzaja zahtjeva/odgovora.
            context: ['kind' => $entry->kind->value, 'attempts' => $entry->attempts, 'post_attempts' => $entry->post_attempts, ...$context],
            actorUserId: null,
            actingOrganizationId: $entry->organization_id,
        ));
        $this->audit->flush();
    }

    private function after(int $seconds): CarbonImmutable
    {
        return CarbonImmutable::now()->addSeconds($seconds);
    }

    private function backoff(int $attempt, bool $short): int
    {
        $list = config('fiscalization.jurisdictions.ba-srp.outbox.backoff_seconds', [15, 60, 300]);
        $values = is_array($list) ? array_values(array_filter($list, 'is_int')) : [];
        $values = $values === [] ? [60] : $values;
        $value = $values[min(max($attempt - 1, 0), count($values) - 1)];

        return $short ? min($value, 300) : $value;
    }

    private function maxPostAttempts(): int
    {
        $max = config('fiscalization.jurisdictions.ba-srp.outbox.max_post_attempts', 8);

        return is_numeric($max) ? max(1, (int) $max) : 8;
    }

    private function windowMinutes(): int
    {
        $v = config('fiscalization.jurisdictions.ba-srp.outbox.reconcile_window_minutes', 30);

        return is_numeric($v) ? max(1, (int) $v) : 30;
    }

    private function minWaitSeconds(): int
    {
        $v = config('fiscalization.jurisdictions.ba-srp.outbox.reconcile_min_wait_seconds', 30);

        return is_numeric($v) ? max(0, (int) $v) : 30;
    }
}
