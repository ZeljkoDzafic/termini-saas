<?php

namespace App\Filament\Resources\Clients\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Schema;

class ClientForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('organization_id')->relationship('organization', 'name')->required()->default(fn() => auth()->user()?->current_organization_id)->searchable()->preload(),
                TextInput::make('first_name')->required(),
                TextInput::make('last_name'),
                TextInput::make('phone')->tel(),
                TextInput::make('email')->email(),
                Textarea::make('notes_internal')->columnSpanFull(),
            ]);
    }
}
