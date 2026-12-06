<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\PriceItems\Pages;

use App\Filament\Practice\Resources\PriceItems\PriceItemResource;
use App\Filament\Practice\Resources\PriceItems\Schemas\PriceItemForm;
use Filament\Resources\Pages\EditRecord;

/**
 * Izmjena stavke (naziv, iznos, aktivnost). Bez brisanja: racuni referenciraju cijenu iz vremena
 * izdavanja (total_amount), pa izmjena cijene ne mijenja izdate racune.
 */
class EditPriceItem extends EditRecord
{
    protected static string $resource = PriceItemResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        return PriceItemForm::normalize($data);
    }
}
