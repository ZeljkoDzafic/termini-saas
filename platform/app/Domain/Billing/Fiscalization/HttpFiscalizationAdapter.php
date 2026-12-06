<?php

declare(strict_types=1);

namespace App\Domain\Billing\Fiscalization;

use App\Domain\Billing\Exceptions\FiscalizationFailedException;
use App\Domain\Billing\FiscalizationAdapter;
use App\Enums\FiscalJurisdiction;
use App\Models\Invoice;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Zajednicka osnova za sve cetiri jurisdikcijske implementacije FiscalizationAdapter-a.
 *
 * Dvije stvari su ovdje, a ne u pojedinacnim adapterima, upravo zato da se ne mogu zaboraviti:
 *
 *  1. `fiscalSafeInvoiceFields()` — JEDINI nacin na koji adapter cita fakturu. Vraca iznos, valutu,
 *     vrijeme i ID; NIKAD ne dotice `price_items`, naziv usluge, `appointment`, `encounter` ni
 *     pacijenta. Naziv stavke cjenovnika u ovom domenu legitimno moze nositi klinicki opis
 *     ("Endodontsko lijecenje — apikalni parodontitis"), pa cinjenica da ga adapteri ne mogu
 *     dohvatiti kroz ovu metodu je strukturna, ne disciplinarna zastita (Ustav §7, AGENTS.md
 *     pravilo 7).
 *  2. Obrada mrezne greske i HTTP statusa — jedinstveno, uz poruke koje ne nose tijelo zahtjeva
 *     ni odgovora (isti razlog: aplikacioni log nije audit log).
 *
 * Konfiguracija se ucitava po pozivu (FiscalizationSettings::load u issueFiscalReceipt), ne u
 * konstruktoru — adapter je singleton u kontejneru, a `enabled` flag se u testovima i pri rotaciji
 * kredencijala mijenja nakon sto je instanca vec razrijesena.
 */
abstract class HttpFiscalizationAdapter implements FiscalizationAdapter
{
    abstract public function jurisdiction(): FiscalJurisdiction;

    /**
     * Fiskalno relevantna polja fakture i NISTA vise.
     *
     * @return array{invoice_id: string, total_amount: string, currency: string, issued_at: string}
     */
    final protected function fiscalSafeInvoiceFields(Invoice $invoice): array
    {
        return [
            'invoice_id' => $invoice->id,
            'total_amount' => (string) $invoice->total_amount,
            'currency' => $invoice->currency,
            'issued_at' => ($invoice->issued_at ?? CarbonImmutable::now())->toIso8601String(),
        ];
    }

    /**
     * @param  array<string, mixed>  $body
     * @param  array<string, string>  $headers
     * @return array<string, mixed>
     *
     * @throws FiscalizationFailedException
     */
    final protected function postJson(
        Invoice $invoice,
        FiscalizationSettings $settings,
        string $path,
        array $body,
        array $headers = [],
    ): array {
        $jurisdiction = $this->jurisdiction();

        try {
            $response = Http::asJson()
                ->acceptJson()
                ->withHeaders($headers)
                ->timeout($settings->timeoutSeconds)
                ->post($settings->endpoint.$path, $body);
        } catch (ConnectionException) {
            // Namjerno BEZ ->getMessage(): poruka HTTP klijenta moze sadrzavati cijeli URL, a URL
            // moze nositi kredencijal u query stringu.
            throw FiscalizationFailedException::unreachable($jurisdiction, $invoice->id);
        }

        if ($response->failed()) {
            throw FiscalizationFailedException::providerRejected($jurisdiction, $invoice->id, $response->status());
        }

        return $this->decodeJson($response, $invoice);
    }

    /**
     * @return array<string, mixed>
     *
     * @throws FiscalizationFailedException
     */
    final protected function decodeJson(Response $response, Invoice $invoice): array
    {
        $decoded = $response->json();

        if (! is_array($decoded)) {
            throw FiscalizationFailedException::missingResponseField(
                $this->jurisdiction(),
                $invoice->id,
                '(JSON objekat)',
            );
        }

        /** @var array<string, mixed> $decoded */
        return $decoded;
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws FiscalizationFailedException
     */
    final protected function requiredField(array $data, string $key, Invoice $invoice): string
    {
        $value = $data[$key] ?? null;

        if (! is_string($value) && ! is_int($value)) {
            throw FiscalizationFailedException::missingResponseField($this->jurisdiction(), $invoice->id, $key);
        }

        $value = trim((string) $value);

        if ($value === '') {
            throw FiscalizationFailedException::missingResponseField($this->jurisdiction(), $invoice->id, $key);
        }

        return $value;
    }

    /**
     * Opciono polje odgovora, suzeno na skalar — FiscalPayload ionako odbija sve osim skalara.
     *
     * @param  array<string, mixed>  $data
     */
    final protected function optionalField(array $data, string $key): string|int|float|bool|null
    {
        $value = $data[$key] ?? null;

        return is_scalar($value) ? $value : null;
    }
}
