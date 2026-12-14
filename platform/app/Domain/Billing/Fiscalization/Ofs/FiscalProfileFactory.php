<?php

declare(strict_types=1);

namespace App\Domain\Billing\Fiscalization\Ofs;

use App\Models\FiscalSetting;
use App\Support\Fiscal\Dto\FiscalProfile;
use App\Support\Fiscal\Exceptions\FiscalConfigurationException;
use App\Support\Fiscal\FiscalTransport;
use App\Support\Fiscal\FiscalUrl;

/** Sklapa FiscalProfile iz postavki organizacije (kljuc se dekriptuje tek ovdje). */
final class FiscalProfileFactory
{
    public function make(FiscalSetting $setting): FiscalProfile
    {
        $url = $setting->base_url;

        if (($url === null || trim($url) === '') && $setting->transport === FiscalTransport::Cloud) {
            $configured = config('fiscalization.jurisdictions.ba-srp.cloud_base_url');
            $url = is_string($configured) ? $configured : null;
        }

        if ($url === null || trim($url) === '') {
            // OFS Cloud URL nije u dokumentaciji: nema zadane vrijednosti.
            throw FiscalConfigurationException::missing('base_url');
        }

        $key = $setting->api_key_enc;

        if ($key === null || $key === '') {
            throw FiscalConfigurationException::missing('api_key');
        }

        $timeout = config('fiscalization.jurisdictions.ba-srp.timeout_seconds', 15);

        return new FiscalProfile(
            jurisdiction: $setting->jurisdiction,
            transport: $setting->transport,
            baseUrl: FiscalUrl::normalize($url),
            apiKey: $key,
            serialNumber: $setting->device_serial,
            cashier: $setting->cashier,
            receiptLayout: $setting->receipt_layout,
            imageFormat: $setting->image_format,
            timeoutSeconds: is_numeric($timeout) ? max(1, (int) $timeout) : 15,
        );
    }
}
