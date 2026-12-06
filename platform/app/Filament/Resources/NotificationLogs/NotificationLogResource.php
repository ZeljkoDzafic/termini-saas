<?php

namespace App\Filament\Resources\NotificationLogs;

use App\Models\NotificationLog;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class NotificationLogResource extends Resource
{
    protected static ?string $model = NotificationLog::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?string $navigationLabel = 'Notifikacije';

    protected static ?string $modelLabel = 'Notifikacija';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('created_at')->label('Kreirano')->dateTime('d.m.Y H:i')->sortable(),
                TextColumn::make('channel')->badge(),
                TextColumn::make('status')->badge()->color(fn (string $state): string => match ($state) {
                    'sent', 'delivered' => 'success',
                    'queued' => 'warning',
                    'failed' => 'danger',
                    default => 'gray',
                }),
                TextColumn::make('recipient_masked')->label('Primalac'),
                TextColumn::make('template_key')->label('Template'),
                TextColumn::make('booking_id')->label('Booking #'),
                TextColumn::make('error')->limit(50)->toggleable(),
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
            'index' => Pages\ListNotificationLogs::route('/'),
        ];
    }
}
