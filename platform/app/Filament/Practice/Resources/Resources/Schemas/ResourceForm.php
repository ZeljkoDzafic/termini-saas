<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\Resources\Schemas;

use App\Enums\ResourceType;
use App\Filament\Practice\Support\PracticeLang;
use App\Models\Location;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

/**
 * tasks.md T101. `organization_id` namjerno NIJE polje na formi — CreateResource ga puni iz
 * TenantContext (isti obrazac kao Locations\Pages\CreateLocation). `location_id` Select je
 * automatski ogranicen na lokacije trenutne organizacije: Location::BelongsToTenant global
 * scope filtrira opcije bez dodatne provjere ovdje.
 */
class ResourceForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('location_id')
                    ->label(PracticeLang::t('practice.ui.lokacija'))
                    ->options(fn (): array => Location::query()->pluck('name', 'id')->all())
                    ->searchable()
                    ->required(),
                Select::make('resource_type')
                    ->label(PracticeLang::t('practice.ui.tip_resursa'))
                    ->options(collect(ResourceType::cases())->reject(fn (ResourceType $type): bool => $type === ResourceType::Table)->mapWithKeys(fn (ResourceType $type): array => [$type->value => $type->name])->all())
                    ->required()
                    ->live(),
                TextInput::make('name')
                    ->label(PracticeLang::t('practice.ui.naziv'))
                    ->required()
                    ->maxLength(255)
                    ->columnSpanFull(),
                TagsInput::make('capabilities')
                    ->label(PracticeLang::t('practice.ui.sposobnosti'))
                    ->default([])
                    ->columnSpanFull(),
                Toggle::make('active')
                    ->label(PracticeLang::t('practice.ui.aktivan'))
                    ->default(true),
            ]);
    }
}
