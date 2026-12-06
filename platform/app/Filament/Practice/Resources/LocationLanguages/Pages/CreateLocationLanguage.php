<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\LocationLanguages\Pages;

use App\Filament\Practice\Resources\LocationLanguages\LocationLanguageResource;
use App\Support\Tenancy\TenantContext;
use Filament\Resources\Pages\CreateRecord;

class CreateLocationLanguage extends CreateRecord
{
    protected static string $resource = LocationLanguageResource::class;

    /**
     * `organization_id` nije polje na formi (vidi Schemas\LocationLanguageForm) — uvijek se puni
     * iz aktivnog tenant konteksta (isti obrazac kao Locations\Pages\CreateLocation), nikad iz
     * inputa klijenta (Ustav §3).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['organization_id'] = app(TenantContext::class)->id();

        return $data;
    }
}
