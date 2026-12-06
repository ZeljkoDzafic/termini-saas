<?php

namespace App\Filament\Resources\StaffProfiles\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class StaffProfileForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('organization_id')->relationship('organization', 'name')->required()->default(fn() => auth()->user()?->current_organization_id)->searchable()->preload(),
                Select::make('user_id')->relationship('user', 'name')->searchable()->preload(),
                TextInput::make('display_name')->required(),
                TextInput::make('color')->placeholder('#10b981'),
                Textarea::make('bio')->columnSpanFull(),
                TextInput::make('photo_path'),
                Toggle::make('is_active')->default(true),
                Toggle::make('is_bookable')->default(true),
                Select::make('services')->relationship('services', 'name')->multiple()->preload()->searchable(),
                Select::make('locations')->relationship('locations', 'name')->multiple()->preload()->searchable(),
            ]);
    }
}
