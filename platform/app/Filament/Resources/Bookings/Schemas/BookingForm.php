<?php

namespace App\Filament\Resources\Bookings\Schemas;

use App\Models\Location;
use App\Models\Service;
use App\Models\StaffProfile;
use App\Models\Client;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Schema;

class BookingForm
{
    public static function configure(Schema $schema): Schema
    {
        $orgId = auth()->user()?->current_organization_id;

        return $schema
            ->components([
                Hidden::make('organization_id')->default($orgId)->required(),
                Select::make('location_id')
                    ->label('Lokacija')
                    ->options(fn () => Location::query()->where('organization_id', $orgId)->pluck('name', 'id'))
                    ->required()
                    ->searchable()
                    ->preload(),
                Select::make('client_id')
                    ->label('Klijent')
                    ->options(fn () => Client::query()->where('organization_id', $orgId)->get()->mapWithKeys(fn ($c) => [$c->id => trim($c->first_name.' '.($c->last_name ?? '')) ?: ('#'.$c->id)])->all())
                    ->searchable()
                    ->preload()
                    ->createOptionForm([
                        TextInput::make('first_name')->required(),
                        TextInput::make('last_name'),
                        TextInput::make('phone'),
                        TextInput::make('email')->email(),
                    ])
                    ->createOptionUsing(function (array $data) use ($orgId) {
                        return \App\Models\Client::create($data + ['organization_id' => $orgId])->id;
                    }),
                Select::make('service_id')
                    ->label('Usluga')
                    ->options(fn () => Service::query()->where('organization_id', $orgId)->where('is_active', true)->pluck('name', 'id'))
                    ->required()
                    ->searchable()
                    ->preload()
                    ->reactive(),
                Select::make('staff_profile_id')
                    ->label('Zaposleni')
                    ->options(fn () => StaffProfile::query()->where('organization_id', $orgId)->where('is_active', true)->pluck('display_name', 'id'))
                    ->searchable()
                    ->preload(),
                DateTimePicker::make('starts_at')->label('Početak')->required()->seconds(false)->native(false),
                DateTimePicker::make('ends_at')->label('Kraj (opcionalno, računa se iz usluge)')->seconds(false)->native(false),
                Select::make('status')->options([
                    'requested' => 'Requested',
                    'confirmed' => 'Confirmed',
                    'completed' => 'Completed',
                    'cancelled' => 'Cancelled',
                    'no_show' => 'No show',
                ])->required()->default('confirmed'),
                Select::make('source')->options([
                    'admin' => 'Admin',
                    'public_web' => 'Public web',
                    'mobile' => 'Mobile',
                    'manual' => 'Manual',
                ])->required()->default('admin'),
                TextInput::make('price_cents_snapshot')->numeric()->label('Cijena (fening/cent)'),
                TextInput::make('currency')->required()->default('BAM')->maxLength(3),
                Textarea::make('client_note')->label('Napomena klijenta')->columnSpanFull(),
                Textarea::make('notes_internal')->label('Interna napomena')->columnSpanFull(),
            ]);
    }
}
