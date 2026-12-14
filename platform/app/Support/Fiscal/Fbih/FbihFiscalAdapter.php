<?php

declare(strict_types=1);

namespace App\Support\Fiscal\Fbih;

use App\Support\Fiscal\Dto\DeviceStatus;
use App\Support\Fiscal\Dto\FiscalOutcome;
use App\Support\Fiscal\Dto\FiscalProfile;
use App\Support\Fiscal\Dto\FiscalRequest;
use App\Support\Fiscal\Exceptions\FiscalNotAvailableException;
use App\Support\Fiscal\FiscalAdapter;

/**
 * Federacija BiH (`ba-fbih`): FAIL-CLOSED SKELET. Nema javne tehnicke specifikacije ni sandboxa
 * (vidi FISKALIZACIJA-FBIH-SRBIJA-2026-12.md), pa se protokol NE pise. Ništa se ne salje i ne
 * izdaje: svaka operacija baca FiscalNotAvailableException. Organizacija u FBiH ostaje na
 * rezimu "external_device" (racun izdaje na svom odobrenom uredjaju, program vodi evidenciju).
 */
final class FbihFiscalAdapter implements FiscalAdapter
{
    public const string JURISDICTION = 'ba-fbih';

    public function jurisdiction(): string
    {
        return self::JURISDICTION;
    }

    public function issue(FiscalRequest $request, FiscalProfile $profile): FiscalOutcome
    {
        throw FiscalNotAvailableException::forJurisdiction(self::JURISDICTION);
    }

    public function refund(FiscalRequest $request, FiscalProfile $profile): FiscalOutcome
    {
        throw FiscalNotAvailableException::forJurisdiction(self::JURISDICTION);
    }

    public function copy(FiscalRequest $request, FiscalProfile $profile): FiscalOutcome
    {
        throw FiscalNotAvailableException::forJurisdiction(self::JURISDICTION);
    }

    public function attention(FiscalProfile $profile): DeviceStatus
    {
        return DeviceStatus::problem(DeviceStatus::PROBLEM_NOT_AVAILABLE);
    }

    public function reconcile(string $requestId, FiscalProfile $profile): ?FiscalOutcome
    {
        throw FiscalNotAvailableException::forJurisdiction(self::JURISDICTION);
    }
}
