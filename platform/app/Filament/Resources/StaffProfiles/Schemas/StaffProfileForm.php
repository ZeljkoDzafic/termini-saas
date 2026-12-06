<?php

namespace App\Filament\Resources\StaffProfiles\Schemas;

use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class StaffProfileForm
{
    public static function configure(Schema $schema): Schema
    {
        $orgId = auth()->user()?->current_organization_id;

        return $schema
            ->components([
                Hidden::make('organization_id')->default($orgId)->required()->dehydrated(),
                Select::make('user_id')->relationship('user', 'name')->label('Korisnik (opcionalno)')->searchable()->preload(),
                TextInput::make('display_name')->label('Ime za prikaz')->required(),
                TextInput::make('color')->placeholder('#10b981'),
                Textarea::make('bio')->columnSpanFull(),
                TextInput::make('photo_path')->label('Foto path'),
                Toggle::make('is_active')->label('Aktivan')->default(true),
                Toggle::make('is_bookable')->label('Može se rezervisati')->default(true),
                Select::make('services')->label('Usluge')
                    ->relationship('services', 'name', modifyQueryUsing: fn ($query) => $query->where('services.organization_id', $orgId))
                    ->multiple()->preload()->searchable(),
                Select::make('locations')->label('Lokacije')
                    ->relationship('locations', 'name', modifyQueryUsing: fn ($query) => $query->where('locations.organization_id', $orgId))
                    ->multiple()->preload()->searchable(),
            ]);
    }
}
