<?php

namespace App\Filament\Resources\BookingEvents;

use App\Models\BookingEvent;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class BookingEventResource extends Resource
{
    protected static ?string $model = BookingEvent::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?string $navigationLabel = 'Audit termina';

    protected static ?string $modelLabel = 'Audit događaj';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('created_at')->label('Vrijeme')->dateTime('d.m.Y H:i:s')->sortable(),
                TextColumn::make('booking_id')->label('Booking #')->sortable(),
                TextColumn::make('type')->label('Tip')->badge(),
                TextColumn::make('actor_user_id')->label('Actor ID'),
                TextColumn::make('old_values')->label('Prije')->formatStateUsing(fn ($state) => is_array($state) ? json_encode($state, JSON_UNESCAPED_UNICODE) : (string) $state)->limit(60),
                TextColumn::make('new_values')->label('Poslije')->formatStateUsing(fn ($state) => is_array($state) ? json_encode($state, JSON_UNESCAPED_UNICODE) : (string) $state)->limit(60),
            ])
            ->defaultSort('created_at', 'desc');
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        $orgId = auth()->user()?->current_organization_id;

        return $orgId ? $query->where('organization_id', $orgId) : $query->whereRaw('1=0');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListBookingEvents::route('/'),
        ];
    }
}
