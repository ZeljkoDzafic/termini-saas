<?php

declare(strict_types=1);

namespace App\Domain\Billing;

use App\Models\Invoice;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * Testni/no-op fiskalni adapter — nikad ne pravi stvaran mrezni poziv ka fiskalnom uredjaju ili
 * drzavnom servisu (isti obrazac kao App\Domain\Directory\Geocoding\NullGeocoder). Vraca
 * sintetsku lokalnu referencu i ne salje niti loguje nikakav sadrzaj fakture.
 *
 * NIKAD NE BINDOVATI U PRODUKCIJI. Ne pravi mrezni poziv, ne upisuje fiskalne kolone na fakturu i
 * ne poznaje jurisdikciju — u produkciji bi znacilo naplacene fakture bez ijednog prometa
 * prijavljenog poreskoj upravi, sto je poreski prekrsaj koji se otkriva tek u kontroli.
 * Produkcijski bind je App\Domain\Billing\Fiscalization\FiscalizationRouter, koji je fail-closed.
 * Ovo ostaje samo za lokalni razvoj i za testove koji ne ispituju fiskalizaciju.
 */
final readonly class NullFiscalizationAdapter implements FiscalizationAdapter
{
    public function issueFiscalReceipt(Invoice $invoice): FiscalReceiptReference
    {
        return new FiscalReceiptReference(
            reference: 'local-'.Str::uuid()->toString(),
            issuedAt: CarbonImmutable::now(),
        );
    }
}
