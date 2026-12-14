<?php

declare(strict_types=1);

namespace App\Support\Fiscal\Ofs;

use App\Support\Fiscal\Dto\DeviceStatus;
use App\Support\Fiscal\Dto\FiscalItem;
use App\Support\Fiscal\Dto\FiscalOutcome;
use App\Support\Fiscal\Dto\FiscalProfile;
use App\Support\Fiscal\Dto\FiscalRequest;
use App\Support\Fiscal\FiscalAdapter;
use App\Support\Fiscal\FiscalKind;
use App\Support\Fiscal\FiscalOutcomeStatus;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;
use Throwable;

/**
 * Republika Srpska (`ba-srp`) preko OFS P5 EFU ESIR API-ja (https://api.ofs.ba, azurirano 18.10.2025).
 *
 * Tok (po dokumentaciji): GET /api/attention -> GET /api/status (poreske oznake ISKLJUCIVO odavde,
 * kesirano kratko; BE/PIN stanje iz `gsc`: 1300 = BE nije prisutan, 1500 = potreban PIN) ->
 * POST /api/invoices {invoiceRequest{invoiceType, transactionType, payment[], items[], cashier,
 * referentDocumentNumber, referentDocumentDT}, print=false, renderReceiptImage=true,
 * receiptImageFormat, receiptLayout} sa zaglavljem RequestId.
 *
 * PIN se NE unosi kroz nas UI (POST /api/pin se ne poziva): otkljucava se na uredjaju.
 * `journal` se ne cita ni ne cuva; izgled racuna za stampu je iskljucivo slika iz odgovora.
 *
 * NEPROVJERENO NA STVARNOM UREDJAJU ni sandboxu: sema tijela greske i tacno ponasanje
 * `/api/invoices/request/{id}` nisu u javnoj dokumentaciji (vidi docs/FISCALIZATION-RS-OFS.md).
 */
final class OfsRsFiscalAdapter implements FiscalAdapter
{
    public const string JURISDICTION = 'ba-srp';

    /** Trajanje kesa statusa uredjaja (sekunde). */
    public const int STATUS_CACHE_SECONDS = 30;

    public function jurisdiction(): string
    {
        return self::JURISDICTION;
    }

    public function issue(FiscalRequest $request, FiscalProfile $profile): FiscalOutcome
    {
        if ($request->kind !== FiscalKind::Sale && $request->kind !== FiscalKind::Training) {
            throw new InvalidArgumentException('issue() prima samo Sale ili Training.');
        }

        return $this->submit($request, $profile);
    }

    public function refund(FiscalRequest $request, FiscalProfile $profile): FiscalOutcome
    {
        if ($request->kind !== FiscalKind::Refund) {
            throw new InvalidArgumentException('refund() prima samo Refund.');
        }

        return $this->submit($request, $profile);
    }

    public function copy(FiscalRequest $request, FiscalProfile $profile): FiscalOutcome
    {
        if ($request->kind !== FiscalKind::Copy) {
            throw new InvalidArgumentException('copy() prima samo Copy.');
        }

        return $this->submit($request, $profile);
    }

    public function attention(FiscalProfile $profile): DeviceStatus
    {
        $client = new OfsClient($profile);

        $attention = $client->attention();

        if ($attention->transportError !== null) {
            return DeviceStatus::problem(DeviceStatus::PROBLEM_UNREACHABLE);
        }

        if ($attention->status === 401 || $attention->status === 403) {
            return DeviceStatus::problem(DeviceStatus::PROBLEM_UNAUTHORIZED);
        }

        if (! $attention->ok()) {
            return DeviceStatus::problem(DeviceStatus::PROBLEM_UNAVAILABLE);
        }

        $reply = $client->status();

        if ($reply->transportError !== null) {
            return DeviceStatus::problem(DeviceStatus::PROBLEM_UNREACHABLE);
        }

        if (! $reply->ok() || $reply->json === null) {
            return DeviceStatus::problem(DeviceStatus::PROBLEM_UNAVAILABLE);
        }

        $status = $this->parseStatus($reply->json);

        Cache::put($this->cacheKey($profile), $status, self::STATUS_CACHE_SECONDS);

        return $status;
    }

    public function reconcile(string $requestId, FiscalProfile $profile): ?FiscalOutcome
    {
        $reply = (new OfsClient($profile))->findByRequestId($requestId);

        if ($reply->transportError === OfsReply::NOT_SENT) {
            return FiscalOutcome::retry('unreachable');
        }

        if ($reply->transportError !== null) {
            return FiscalOutcome::unknown('lookup_transport');
        }

        if (! $reply->ok()) {
            return $reply->status >= 500
                ? FiscalOutcome::retry('lookup_http_5xx', $reply->status)
                : FiscalOutcome::unknown('lookup_http_'.$reply->status, $reply->status);
        }

        // Dokumentacija: ako fiskalizacije nije bilo, odgovor je prazan.
        if ($reply->emptyBody || $reply->json === null || ! $this->hasInvoiceNumber($reply->json)) {
            return null;
        }

        return $this->parseInvoice($reply->json, $profile, printError: false) ?? FiscalOutcome::unknown('malformed_response', $reply->status);
    }

    private function submit(FiscalRequest $request, FiscalProfile $profile): FiscalOutcome
    {
        $invalid = $this->validate($request);

        if ($invalid !== null) {
            return FiscalOutcome::rejected($invalid);
        }

        $status = $this->cachedStatus($profile);

        if (! $status->isReady()) {
            // Nista nije poslato: sigurno se moze ponoviti.
            return FiscalOutcome::retry($status->problem ?? DeviceStatus::PROBLEM_UNAVAILABLE);
        }

        foreach ($request->items as $item) {
            if ($item->taxLabel === null || $item->taxLabel === '') {
                return FiscalOutcome::rejected('missing_tax_label');
            }

            if (! $status->hasLabel($item->taxLabel)) {
                return FiscalOutcome::rejected('unknown_tax_label');
            }
        }

        $reply = (new OfsClient($profile))->postInvoice($this->body($request, $profile), $request->requestId);

        if ($reply->transportError === OfsReply::NOT_SENT) {
            return FiscalOutcome::retry('unreachable');
        }

        if ($reply->transportError !== null) {
            return FiscalOutcome::unknown('transport');
        }

        if ($reply->ok()) {
            if ($reply->json !== null && $this->hasInvoiceNumber($reply->json)) {
                return $this->parseInvoice($reply->json, $profile, printError: false)
                    ?? FiscalOutcome::unknown('malformed_response', $reply->status);
            }

            // 200/204 bez broja racuna: ne znamo da li je fiskalizovano.
            return FiscalOutcome::unknown('malformed_response', $reply->status);
        }

        // Fiskalizacija obavljena, greska tek pri stampi: invoiceResponse u tijelu greske.
        if ($reply->json !== null && array_key_exists('invoiceResponse', $reply->json)) {
            $embedded = $reply->json['invoiceResponse'];

            if (is_array($embedded) && $this->hasInvoiceNumber($embedded)) {
                return $this->parseInvoice($embedded, $profile, printError: true)
                    ?? FiscalOutcome::unknown('malformed_response', $reply->status);
            }

            return FiscalOutcome::unknown('print_error_unparsable', $reply->status);
        }

        if ($reply->status >= 500) {
            return FiscalOutcome::retry('http_5xx', $reply->status);
        }

        return FiscalOutcome::rejected(in_array($reply->status, [401, 403], true) ? 'unauthorized' : 'http_'.$reply->status, $reply->status);
    }

    private function validate(FiscalRequest $request): ?string
    {
        if ($request->items === []) {
            return 'no_items';
        }

        if ($request->payments === []) {
            return 'no_payments';
        }

        foreach ($request->items as $item) {
            $length = strlen($item->code);

            if ($length < 8 || $length > 14 || ! ctype_digit($item->code)) {
                return 'invalid_item_code';
            }

            if (trim($item->name) === '') {
                return 'invalid_item_name';
            }
        }

        if (bccomp($request->itemsTotal(), $request->paymentsTotal(), 2) !== 0) {
            return 'amount_mismatch';
        }

        if (preg_match('/^[A-Za-z0-9]{1,32}$/', $request->requestId) !== 1) {
            return 'invalid_request_id';
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private function body(FiscalRequest $request, FiscalProfile $profile): array
    {
        [$invoiceType, $transactionType] = match ($request->kind) {
            FiscalKind::Sale => ['Normal', 'Sale'],
            FiscalKind::Refund => ['Normal', 'Refund'],
            FiscalKind::Copy => ['Copy', 'Sale'],
            FiscalKind::Training => ['Training', 'Sale'],
        };

        $invoiceRequest = [
            'invoiceType' => $invoiceType,
            'transactionType' => $transactionType,
            'payment' => array_map(fn ($p): array => [
                'amount' => $this->money($p->amount),
                'paymentType' => $p->type->value,
            ], $request->payments),
            'items' => array_map(fn (FiscalItem $i): array => [
                'name' => $i->name,
                'gtin' => $i->code,
                'labels' => [(string) $i->taxLabel],
                'totalAmount' => $this->money($i->totalAmount),
                'unitPrice' => $this->money($i->unitPrice),
                'quantity' => round((float) $i->quantity, 3),
            ], $request->items),
        ];

        $cashier = $request->cashier ?? $profile->cashier;
        if ($cashier !== null && trim($cashier) !== '') {
            $invoiceRequest['cashier'] = $cashier;
        }

        if ($request->reference !== null) {
            // Broj FISKALNOG racuna i vrijeme njegove fiskalizacije — ne nas interni broj fakture.
            $invoiceRequest['referentDocumentNumber'] = $request->reference->fiscalNumber;
            $invoiceRequest['referentDocumentDT'] = $request->reference->fiscalizedAt->format('Y-m-d\TH:i:s.vP');
        }

        return [
            'invoiceRequest' => $invoiceRequest,
            // Stampu i PDF radi program iz slike u odgovoru; uredjaj ne stampa sam.
            'print' => false,
            'renderReceiptImage' => true,
            'receiptImageFormat' => $profile->imageFormat,
            'receiptLayout' => $profile->receiptLayout,
        ];
    }

    private function money(string $value): float
    {
        return round((float) $value, 2);
    }

    /**
     * @param  array<array-key, mixed>  $json
     */
    private function hasInvoiceNumber(array $json): bool
    {
        return is_string($json['invoiceNumber'] ?? null) && trim($json['invoiceNumber']) !== '';
    }

    /**
     * @param  array<array-key, mixed>  $json
     */
    private function parseInvoice(array $json, FiscalProfile $profile, bool $printError): ?FiscalOutcome
    {
        $number = $json['invoiceNumber'] ?? null;

        if (! is_string($number) || trim($number) === '') {
            return null;
        }

        $image = match ($profile->imageFormat) {
            'Pdf' => $this->str($json, 'invoiceImagePdfBase64'),
            'Html' => $this->str($json, 'invoiceImageHtml'),
            default => $this->str($json, 'invoiceImagePngBase64'),
        };

        $taxItems = [];
        foreach (is_array($json['taxItems'] ?? null) ? $json['taxItems'] : [] as $item) {
            if (is_array($item)) {
                $taxItems[] = [
                    'label' => $item['label'] ?? null,
                    'rate' => $item['rate'] ?? null,
                    'amount' => $item['amount'] ?? null,
                    'category' => $item['categoryName'] ?? null,
                ];
            }
        }

        $total = $json['totalAmount'] ?? null;
        $revision = $json['taxGroupRevision'] ?? null;

        try {
            $issuedAt = is_string($json['sdcDateTime'] ?? null) ? CarbonImmutable::parse($json['sdcDateTime']) : null;
        } catch (Throwable) {
            $issuedAt = null;
        }

        return new FiscalOutcome(
            status: FiscalOutcomeStatus::Fiscalized,
            fiscalNumber: trim($number),
            counter: $this->str($json, 'invoiceCounter'),
            issuedAt: $issuedAt,
            totalAmount: is_numeric($total) ? number_format((float) $total, 2, '.', '') : null,
            verificationUrl: $this->str($json, 'verificationUrl'),
            qrCode: $this->str($json, 'verificationQRCode'),
            signature: $this->str($json, 'signature'),
            signedBy: $this->str($json, 'signedBy'),
            deviceSerial: $this->str($json, 'mrc'),
            tin: $this->str($json, 'tin'),
            taxGroupRevision: is_numeric($revision) ? (int) $revision : null,
            taxItems: $taxItems,
            image: $image,
            imageFormat: $image !== null ? $profile->imageFormat : null,
            messages: $this->str($json, 'messages'),
            printError: $printError,
        );
    }

    /**
     * @param  array<array-key, mixed>  $json
     */
    private function str(array $json, string $key): ?string
    {
        $value = $json[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * @param  array<array-key, mixed>  $json
     */
    private function parseStatus(array $json): DeviceStatus
    {
        $gsc = [];
        foreach (is_array($json['gsc'] ?? null) ? $json['gsc'] : [] as $code) {
            if (is_string($code) || is_int($code)) {
                $gsc[] = (string) $code;
            }
        }

        try {
            $deviceTime = is_string($json['sdcDateTime'] ?? null) ? CarbonImmutable::parse($json['sdcDateTime']) : CarbonImmutable::now();
        } catch (Throwable) {
            $deviceTime = CarbonImmutable::now();
        }

        $group = $this->currentGroup($json, $deviceTime);
        $labels = [];
        $groupId = null;

        if ($group !== null) {
            $groupId = is_numeric($group['groupId'] ?? null) ? (int) $group['groupId'] : null;

            foreach (is_array($group['taxCategories'] ?? null) ? $group['taxCategories'] : [] as $category) {
                foreach (is_array($category) && is_array($category['taxRates'] ?? null) ? $category['taxRates'] : [] as $rate) {
                    if (is_array($rate) && is_string($rate['label'] ?? null) && $rate['label'] !== '') {
                        $value = $rate['rate'] ?? null;
                        $labels[$rate['label']] = is_int($value) || is_float($value) ? $value : null;
                    }
                }
            }
        }

        $problem = null;
        if (in_array('1300', $gsc, true)) {
            $problem = DeviceStatus::PROBLEM_SECURE_ELEMENT_MISSING;
        } elseif (in_array('1500', $gsc, true)) {
            $problem = DeviceStatus::PROBLEM_PIN_REQUIRED;
        }

        return new DeviceStatus(
            problem: $problem,
            gsc: $gsc,
            taxLabels: $labels,
            taxGroupId: $groupId,
            deviceTime: $deviceTime,
            deviceSerial: $this->str($json, 'deviceSerialNumber'),
            lastInvoiceNumber: $this->str($json, 'lastInvoiceNumber'),
            softwareVersion: $this->str($json, 'softwareVersion'),
        );
    }

    /**
     * Aktuelna grupa poreskih stopa: `currentTaxRates` ako ga uredjaj vraca, inace posljednja grupa iz
     * `allTaxRates` cije je `validFrom` <= vrijeme uredjaja.
     *
     * @param  array<array-key, mixed>  $json
     * @return array<array-key, mixed>|null
     */
    private function currentGroup(array $json, CarbonImmutable $deviceTime): ?array
    {
        if (is_array($json['currentTaxRates'] ?? null)) {
            return $json['currentTaxRates'];
        }

        $best = null;
        $bestFrom = null;

        foreach (is_array($json['allTaxRates'] ?? null) ? $json['allTaxRates'] : [] as $group) {
            if (! is_array($group) || ! is_string($group['validFrom'] ?? null)) {
                continue;
            }

            try {
                $from = CarbonImmutable::parse($group['validFrom']);
            } catch (Throwable) {
                continue;
            }

            if ($from->greaterThan($deviceTime)) {
                continue;
            }

            if ($bestFrom === null || $from->greaterThan($bestFrom)) {
                $best = $group;
                $bestFrom = $from;
            }
        }

        return $best;
    }

    private function cachedStatus(FiscalProfile $profile): DeviceStatus
    {
        $cached = Cache::get($this->cacheKey($profile));

        return $cached instanceof DeviceStatus ? $cached : $this->attention($profile);
    }

    /** Kljuc kesa ne sadrzi API kljuc. */
    private function cacheKey(FiscalProfile $profile): string
    {
        return 'fiscal:ofs:status:'.sha1($profile->baseUrl.'|'.($profile->serialNumber ?? ''));
    }
}
