<?php

namespace App\Filament\Resources\Services\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class ServiceForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('organization_id')->relationship('organization', 'name')->required()->default(fn() => auth()->user()?->current_organization_id)->searchable()->preload(),
                TextInput::make('name')->required(),
                Textarea::make('description')->columnSpanFull(),
                TextInput::make('category'),
                TextInput::make('duration_minutes')->required()->numeric()->default(30)->minValue(5),
                TextInput::make('buffer_before_minutes')->required()->numeric()->default(0)->minValue(0),
                TextInput::make('buffer_after_minutes')->required()->numeric()->default(0)->minValue(0),
                TextInput::make('price_cents')->numeric()->minValue(0)->helperText('Cijena u feninzima/centima (npr. 2500 = 25.00)'),
                TextInput::make('price_from_cents')->numeric()->minValue(0),
                TextInput::make('currency')->required()->default('BAM')->maxLength(3),
                Toggle::make('is_active')->default(true),
                Toggle::make('is_public')->default(true),
                Toggle::make('requires_staff')->default(true),
            ]);
    }
}
