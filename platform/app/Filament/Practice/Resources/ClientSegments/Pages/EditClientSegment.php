<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\ClientSegments\Pages;

use App\Filament\Practice\Resources\ClientSegments\ClientSegmentResource;
use Filament\Resources\Pages\EditRecord;

class EditClientSegment extends EditRecord
{
    protected static string $resource = ClientSegmentResource::class;

    /**
     * Prazna polja se ne cuvaju u pravilima (null/"" znaci "bez ovog uslova").
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data['rules'] = CreateClientSegment::cleanRules($data['rules'] ?? []);

        return $data;
    }
}
