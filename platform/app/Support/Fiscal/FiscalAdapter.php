<?php

declare(strict_types=1);

namespace App\Support\Fiscal;

use App\Support\Fiscal\Dto\DeviceStatus;
use App\Support\Fiscal\Dto\FiscalOutcome;
use App\Support\Fiscal\Dto\FiscalProfile;
use App\Support\Fiscal\Dto\FiscalRequest;
use App\Support\Fiscal\Exceptions\FiscalNotAvailableException;

/**
 * Jurisdikcija-neutralan ugovor fiskalnog adaptera. Jezgro (outbox, UI) zna samo ovo; protokol
 * (OFS invoiceRequest, buduci FBiH) zivi iza implementacije.
 *
 * Pravila za implementacije:
 *  - metode NE bacaju izuzetke za mrezne i protokolarne greske nego ih normalizuju u FiscalOutcome
 *    (Fiscalized | Rejected | Unknown | Retry); izuzeci su samo za "jurisdikcija nije dostupna"
 *    ({@see FiscalNotAvailableException}) i neispravnu konfiguraciju;
 *  - nista se ne loguje i ne stavlja u poruke: URL, kljuc, tijelo zahtjeva/odgovora;
 *  - adapter nikad ne izmislja poreske oznake: samo oznake koje uredjaj vrati u statusu.
 */
interface FiscalAdapter
{
    /** Kljuc jurisdikcije: 'ba-srp' | 'ba-fbih'. */
    public function jurisdiction(): string;

    /** Promet (Sale) ili probni racun (Training). */
    public function issue(FiscalRequest $request, FiscalProfile $profile): FiscalOutcome;

    /** Refundacija fiskalizovanog racuna; $request->reference = broj FISKALNOG racuna. */
    public function refund(FiscalRequest $request, FiscalProfile $profile): FiscalOutcome;

    /** Kopija racuna (nije novi promet); $request->reference = broj FISKALNOG racuna. */
    public function copy(FiscalRequest $request, FiscalProfile $profile): FiscalOutcome;

    /** Preflight: je li uredjaj dostupan i spreman, plus dozvoljene poreske oznake. Ne izdaje racun. */
    public function attention(FiscalProfile $profile): DeviceStatus;

    /**
     * Razrjesavanje nepoznatog ishoda po RequestId: Fiscalized ako je racun postoji; null ako je
     * POTVRDJENO da ga nema; Unknown/Retry ako se ne moze utvrditi (uredjaj nedostupan, neocekivan odgovor).
     */
    public function reconcile(string $requestId, FiscalProfile $profile): ?FiscalOutcome;
}
