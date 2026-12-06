<?php

namespace App\Filament\Resources\Services\Schemas;

use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class ServiceForm
{
    public static function configure(Schema $schema): Schema
    {
        $orgId = auth()->user()?->current_organization_id;

        return $schema
            ->components([
                Hidden::make('organization_id')->default($orgId)->required()->dehydrated(),
                TextInput::make('name')->label('Naziv')->required(),
                Textarea::make('description')->label('Opis')->columnSpanFull(),
                TextInput::make('category')->label('Kategorija'),
                TextInput::make('duration_minutes')->label('Trajanje (min)')->required()->numeric()->default(30)->minValue(5),
                TextInput::make('buffer_before_minutes')->label('Buffer prije (min)')->required()->numeric()->default(0)->minValue(0),
                TextInput::make('buffer_after_minutes')->label('Buffer poslije (min)')->required()->numeric()->default(0)->minValue(0),
                TextInput::make('price_cents')->label('Cijena (fening/cent)')->numeric()->minValue(0),
                TextInput::make('price_from_cents')->label('Cijena od (fening/cent)')->numeric()->minValue(0),
                TextInput::make('currency')->required()->default('BAM')->maxLength(3),
                Toggle::make('is_active')->label('Aktivna')->default(true),
                Toggle::make('is_public')->label('Javna')->default(true),
                Toggle::make('requires_staff')->label('Zahtijeva zaposlenog')->default(true),
            ]);
    }
}
