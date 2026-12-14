<?php

declare(strict_types=1);

namespace Tests\Feature\Billing\Support;

use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Response;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * Lazni OFS P5 EFU uredjaj prema javnoj dokumentaciji (https://api.ofs.ba): /api/attention,
 * /api/status, POST /api/invoices (+ RequestId), GET /api/invoices/request/{id}. Nije stvaran
 * uredjaj ni sandbox: oblik odgovora je preuzet iz primjera u dokumentaciji, a sema tijela greske
 * (koje dokumentacija ne opisuje) je pretpostavka testa.
 */
final class FakeOfsDevice
{
    public const string KEY = 'TEST-API-KEY-NOT-A-SECRET';

    public bool $reachable = true;

    /** @var list<string> */
    public array $gsc = [];

    /** @var array<string, mixed> */
    public array $statusOverride = [];

    /** @var list<array<string, mixed>> */
    public array $posts = [];

    /** @var list<string> */
    public array $paths = [];

    /** @var list<Request> */
    public array $requests = [];

    /** @var list<string|array{status: int}> */
    public array $postQueue = [];

    /** @var array<string, array<string, mixed>> */
    public array $known = [];

    public bool $lookupFails = false;

    private int $counter = 100;

    public function install(): void
    {
        Http::preventStrayRequests();
        Http::fake(fn (Request $request) => $this->handle($request));
    }

    /**
     * @return PromiseInterface|Response
     */
    private function handle(Request $request): mixed
    {
        $path = (string) parse_url($request->url(), PHP_URL_PATH);
        $this->paths[] = $request->method().' '.$path;
        $this->requests[] = $request;

        if (! $this->reachable) {
            throw new ConnectionException('cURL error 7: Failed to connect to device');
        }

        if (! $request->hasHeader('Authorization', 'Bearer '.self::KEY)) {
            return Http::response('', 401);
        }

        if ($path === '/api/attention') {
            return Http::response('', 200);
        }

        if ($path === '/api/status') {
            return Http::response([...$this->status(), ...$this->statusOverride], 200);
        }

        if ($path === '/api/invoices' && $request->method() === 'POST') {
            return $this->post($request);
        }

        if (str_starts_with($path, '/api/invoices/request/')) {
            if ($this->lookupFails) {
                throw new ConnectionException('cURL error 28: Operation timed out');
            }

            $found = $this->known[substr($path, strlen('/api/invoices/request/'))] ?? null;

            return $found === null ? Http::response('', 200) : Http::response($found, 200);
        }

        return Http::response('', 404);
    }

    private function post(Request $request): mixed
    {
        $requestId = $request->header('RequestId')[0] ?? '';
        /** @var array<string, mixed> $body */
        $body = $request->data();
        $this->posts[] = ['request_id' => $requestId, 'body' => $body, 'headers' => $request->headers()];

        $behavior = array_shift($this->postQueue) ?? 'ok';

        if (is_array($behavior)) {
            return Http::response(['error' => 'device error'], $behavior['status']);
        }

        if ($behavior === 'lost') {
            throw new ConnectionException('cURL error 28: Operation timed out');
        }

        $invoice = $this->fiscalize($requestId, $body);

        return match ($behavior) {
            'timeout_after' => throw new ConnectionException('cURL error 28: Operation timed out'),
            'print_error' => Http::response(['error' => 'no paper', 'invoiceResponse' => $invoice], 500),
            default => Http::response($invoice, 200),
        };
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private function fiscalize(string $requestId, array $body): array
    {
        $this->counter++;
        /** @var array<string, mixed> $request */
        $request = $body['invoiceRequest'] ?? [];
        $payments = is_array($request['payment'] ?? null) ? $request['payment'] : [];
        $total = array_sum(array_map(fn ($p) => is_array($p) ? (float) ($p['amount'] ?? 0) : 0.0, $payments));

        $invoice = [
            'invoiceNumber' => 'TESTDEVI-TESTDEVI-'.$this->counter,
            'invoiceCounter' => $this->counter.'/'.$this->counter.'ПП',
            'journal' => 'JOURNAL-MUST-NEVER-BE-STORED',
            'totalAmount' => $total,
            'signature' => 'SIGNATURE-BASE64',
            'signedBy' => 'TESTDEVI',
            'verificationQRCode' => 'QR-BASE64',
            'verificationUrl' => 'https://sandbox.suf.example/v/?vl=TEST'.$this->counter,
            'taxItems' => [['label' => 'F', 'rate' => 0, 'amount' => 0, 'categoryName' => 'Bez PDV']],
            'sdcDateTime' => '2026-12-14T10:00:00.123+01:00',
            'mrc' => '01-0001-TESTSERIAL',
            'tin' => '123456789',
            'taxGroupRevision' => 7,
            'messages' => 'Успешно',
            'invoiceImagePngBase64' => 'UE5HLUlNQUdF',
        ];

        $this->known[$requestId] = $invoice;

        return $invoice;
    }

    /**
     * @return array<string, mixed>
     */
    private function status(): array
    {
        return [
            'sdcDateTime' => '2026-12-14T10:00:00.000+01:00',
            'gsc' => $this->gsc,
            'deviceSerialNumber' => '01-0001-TESTSERIAL',
            'lastInvoiceNumber' => 'TESTDEVI-TESTDEVI-'.$this->counter,
            'softwareVersion' => '77.4.0',
            'allTaxRates' => [[
                'groupId' => 1,
                'validFrom' => '2021-11-01T02:00:00.000+01:00',
                'taxCategories' => [['categoryType' => 0, 'name' => 'Bez PDV', 'orderId' => 1, 'taxRates' => [['label' => 'F', 'rate' => 0]]]],
            ]],
            'currentTaxRates' => [
                'groupId' => 2,
                'validFrom' => '2021-11-01T02:00:00.000+01:00',
                'taxCategories' => [
                    ['categoryType' => 0, 'name' => 'Bez PDV', 'orderId' => 1, 'taxRates' => [['label' => 'F', 'rate' => 0]]],
                    ['categoryType' => 1, 'name' => 'PDV', 'orderId' => 2, 'taxRates' => [['label' => 'Ђ', 'rate' => 17]]],
                ],
            ],
        ];
    }
}
