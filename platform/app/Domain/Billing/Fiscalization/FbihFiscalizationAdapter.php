<?php

declare(strict_types=1);

namespace App\Domain\Billing\Fiscalization;

use App\Domain\Billing\FiscalReceiptReference;
use App\Enums\FiscalJurisdiction;
use App\Models\Invoice;
use App\Support\Fiscal\Exceptions\FiscalNotAvailableException;

/**
 * Federacija BiH (`ba-fbih`): FAIL-CLOSED SKELET. Za FBiH ne postoji javna tehnicka specifikacija
 * ni sandbox, pa se protokol ne pise i nista se ne izdaje: svaki poziv baca "not available".
 * Raniji skelet sa izmisljenom putanjom `/fiscal/receipts` je uklonjen. Organizacija u FBiH ostaje
 * na rezimu external_device. Vidi App\Support\Fiscal\Fbih\FbihFiscalAdapter.
 */
final class FbihFiscalizationAdapter extends HttpFiscalizationAdapter
{
    public function jurisdiction(): FiscalJurisdiction
    {
        return FiscalJurisdiction::BosniaFbih;
    }

    public function issueFiscalReceipt(Invoice $invoice): FiscalReceiptReference
    {
        throw FiscalNotAvailableException::forJurisdiction($this->jurisdiction()->value);
    }
}
