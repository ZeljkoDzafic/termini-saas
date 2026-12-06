<?php

namespace App\Filament\Resources\Bookings\Schemas;

use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Schema;

class BookingForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('organization_id')->relationship('organization', 'name')->required()->default(fn() => auth()->user()?->current_organization_id)->searchable()->preload(),
                Select::make('location_id')->relationship('location', 'name')->required()->searchable()->preload(),
                Select::make('client_id')->relationship('client', 'first_name')->searchable()->preload(),
                Select::make('staff_profile_id')->relationship('staffProfile', 'display_name')->searchable()->preload(),
                Select::make('service_id')->relationship('service', 'name')->required()->searchable()->preload(),
                DateTimePicker::make('starts_at')->required()->seconds(false),
                DateTimePicker::make('ends_at')->required()->seconds(false),
                Select::make('status')->options([
                    'requested'=>'Requested','confirmed'=>'Confirmed','completed'=>'Completed','cancelled'=>'Cancelled','no_show'=>'No show'
                ])->required()->default('confirmed'),
                Select::make('source')->options(['admin'=>'Admin','public_web'=>'Public web','mobile'=>'Mobile','manual'=>'Manual'])->required()->default('admin'),
                TextInput::make('price_cents_snapshot')->numeric(),
                TextInput::make('currency')->required()->default('BAM')->maxLength(3),
                Textarea::make('notes_internal')->columnSpanFull(),
                Textarea::make('client_note')->columnSpanFull(),
                TextInput::make('cancel_reason'),
            ]);
    }
}
