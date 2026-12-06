<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\ProviderProfiles\Pages;

use App\Filament\Practice\Resources\ProviderProfiles\ProviderProfileResource;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

/**
 * T109 — "Javni pregled" profesionalnog profila prije objave. ViewRecord::mount() autorizuje
 * preko ProviderProfilePolicy::view() (aktivan angažman u trenutnoj organizaciji + owner_admin),
 * a ProviderProfileResource::getEloquentQuery() dodatno sakriva profile stomatologa bez aktivnog
 * angažmana u tenant kontekstu prije nego autorizacija uopšte dođe na red. Sadržaj stranice je
 * Schemas\ProviderProfilePublicPreview — isti serializer kao javni endpoint, ne kopija logike.
 */
class ViewProviderProfile extends ViewRecord
{
    protected static string $resource = ProviderProfileResource::class;

    public function getTitle(): string
    {
        return 'Javni pregled';
    }

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make(),
        ];
    }
}
