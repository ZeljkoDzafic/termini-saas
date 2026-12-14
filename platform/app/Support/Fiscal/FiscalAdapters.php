<?php

declare(strict_types=1);

namespace App\Support\Fiscal;

use App\Support\Fiscal\Exceptions\FiscalNotAvailableException;
use App\Support\Fiscal\Fbih\FbihFiscalAdapter;
use App\Support\Fiscal\Ofs\OfsRsFiscalAdapter;
use Illuminate\Contracts\Container\Container;

/** Registar adaptera po kljucu jurisdikcije. Nepoznata jurisdikcija = fail-closed. */
final class FiscalAdapters
{
    private const array MAP = [
        OfsRsFiscalAdapter::JURISDICTION => OfsRsFiscalAdapter::class,
        FbihFiscalAdapter::JURISDICTION => FbihFiscalAdapter::class,
    ];

    public function __construct(private readonly Container $container) {}

    public function for(string $jurisdiction): FiscalAdapter
    {
        $class = self::MAP[$jurisdiction] ?? null;

        if ($class === null) {
            throw FiscalNotAvailableException::forJurisdiction($jurisdiction);
        }

        return $this->container->make($class);
    }
}
