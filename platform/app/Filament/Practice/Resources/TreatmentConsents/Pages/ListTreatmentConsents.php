<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\TreatmentConsents\Pages;

use App\Filament\Practice\Resources\TreatmentConsents\TreatmentConsentResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListTreatmentConsents extends ListRecords
{
    protected static string $resource = TreatmentConsentResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
