<?php

namespace App\Filament\Resources\Clients\Schemas;

use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class ClientForm
{
    public static function configure(Schema $schema): Schema
    {
        $orgId = auth()->user()?->current_organization_id;

        return $schema
            ->components([
                Hidden::make('organization_id')->default($orgId)->required()->dehydrated(),
                TextInput::make('first_name')->label('Ime')->required(),
                TextInput::make('last_name')->label('Prezime'),
                TextInput::make('phone')->label('Telefon')->tel(),
                TextInput::make('email')->label('Email')->email(),
                Textarea::make('notes_internal')->label('Interne napomene')->columnSpanFull(),
            ]);
    }
}
