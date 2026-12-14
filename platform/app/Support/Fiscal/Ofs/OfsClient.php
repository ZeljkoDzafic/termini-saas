<?php

declare(strict_types=1);

namespace App\Support\Fiscal\Ofs;

use App\Support\Fiscal\Dto\FiscalProfile;
use App\Support\Fiscal\FiscalTransport;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Tanki HTTP klijent nad dokumentovanim OFS P5 EFU endpointima (https://api.ofs.ba):
 *  GET /api/attention, GET /api/status, POST /api/invoices, GET /api/invoices/request/{id}.
 * Nema poreske logike. Zaglavlja: Authorization: Bearer <kljuc> (uvijek), X-Teron-SerialNumber
 * (samo OFS Cloud), RequestId (samo POST /api/invoices), Content-Type: application/json; charset=UTF-8.
 *
 * Mrezne greske se klasifikuju bez prenosa poruke izuzetka (ona moze sadrzavati URL):
 * cURL 6/7/35/60 = veza nije ni uspostavljena (zahtjev sigurno nije stigao), sve ostalo
 * (timeout, prekid veze, prazan odgovor) = ishod nepoznat.
 */
final class OfsClient
{
    private const array NOT_SENT_CURL_CODES = [6, 7, 35, 60];

    public function __construct(private readonly FiscalProfile $profile) {}

    public function attention(): OfsReply
    {
        return $this->send(fn (PendingRequest $r): Response => $r->get($this->url('/api/attention')));
    }

    public function status(): OfsReply
    {
        return $this->send(fn (PendingRequest $r): Response => $r->get($this->url('/api/status')));
    }

    /**
     * @param  array<string, mixed>  $body
     */
    public function postInvoice(array $body, string $requestId): OfsReply
    {
        return $this->send(fn (PendingRequest $r): Response => $r
            ->withHeaders(['RequestId' => $requestId])
            ->withBody((string) json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'application/json; charset=UTF-8')
            ->post($this->url('/api/invoices')));
    }

    public function findByRequestId(string $requestId): OfsReply
    {
        return $this->send(fn (PendingRequest $r): Response => $r->get($this->url('/api/invoices/request/'.rawurlencode($requestId))));
    }

    /**
     * @param  callable(PendingRequest): Response  $call
     */
    private function send(callable $call): OfsReply
    {
        $request = Http::acceptJson()
            ->withToken($this->profile->apiKey())
            ->timeout($this->profile->timeoutSeconds)
            ->connectTimeout(min(5, $this->profile->timeoutSeconds));

        if ($this->profile->transport === FiscalTransport::Cloud && $this->profile->serialNumber !== null) {
            $request = $request->withHeaders(['X-Teron-SerialNumber' => $this->profile->serialNumber]);
        }

        try {
            $response = $call($request);
        } catch (ConnectionException $e) {
            // Namjerno bez poruke izuzetka (URL).
            return OfsReply::transport($this->classify($e->getMessage()));
        }

        $body = trim($response->body());
        $json = $body === '' ? null : $response->json();

        return new OfsReply($response->status(), is_array($json) ? $json : null, $body === '');
    }

    private function classify(string $message): string
    {
        if (preg_match('/cURL error (\d+)/', $message, $m) === 1 && in_array((int) $m[1], self::NOT_SENT_CURL_CODES, true)) {
            return OfsReply::NOT_SENT;
        }

        // Laravel Http::failedConnection() i poruke bez cURL koda: "Connection refused"/"Could not resolve".
        if (preg_match('/refused|could not resolve|resolve host/i', $message) === 1) {
            return OfsReply::NOT_SENT;
        }

        return OfsReply::UNKNOWN;
    }

    private function url(string $path): string
    {
        return rtrim($this->profile->baseUrl, '/').$path;
    }
}
