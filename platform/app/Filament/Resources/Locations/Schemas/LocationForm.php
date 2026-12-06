<?php

namespace App\Filament\Resources\Locations\Schemas;

use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class LocationForm
{
    public static function configure(Schema $schema): Schema
    {
        $orgId = auth()->user()?->current_organization_id;

        return $schema->components([
            Hidden::make('organization_id')->default($orgId)->required()->dehydrated(),
            TextInput::make('name')->label('Naziv')->required(),
            TextInput::make('address')->label('Adresa'),
            TextInput::make('city')->label('Grad'),
            TextInput::make('country_code')->label('Država')->default('BA')->maxLength(2),
            TextInput::make('timezone')->default('Europe/Sarajevo')->required(),
            TextInput::make('phone')->tel(),
            TextInput::make('email')->email(),
            Toggle::make('is_public')->label('Javna')->default(true),
        ]);
    }
}
