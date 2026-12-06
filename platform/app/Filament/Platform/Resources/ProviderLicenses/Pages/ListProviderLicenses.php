<?php

declare(strict_types=1);

namespace App\Filament\Platform\Resources\ProviderLicenses\Pages;

use App\Filament\Platform\Resources\ProviderLicenses\ProviderLicenseResource;
use Filament\Resources\Pages\ListRecords;

class ListProviderLicenses extends ListRecords
{
    protected static string $resource = ProviderLicenseResource::class;

    protected function getHeaderActions(): array
    {
        return [
            //  Nema CreateAction — licenca se unosi kroz provider onboarding (van dosega ovog
            //  resursa), platform admin ovdje samo verifikuje/odbija.
        ];
    }
}
