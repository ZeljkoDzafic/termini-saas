<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\MessageThreads;

use App\Filament\Practice\Resources\MessageThreads\Pages\ListMessageThreads;
use App\Filament\Practice\Resources\MessageThreads\Pages\ViewMessageThread;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeNavigationGroup;
use App\Filament\Practice\Support\PracticeOptions;
use App\Models\Message;
use App\Models\MessageThread;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Prepiska klijent <-> biznis uz termin. Tekst poruka je sifrovan; klijent ga cita i odgovara na
 * stranici iza potpisanog linka, a kroz kanale ide samo obavijest sa tim linkom.
 */
class MessageThreadResource extends Resource
{
    protected static ?string $model = MessageThread::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftRight;

    protected static string|UnitEnum|null $navigationGroup = PracticeNavigationGroup::Patients;

    protected static ?string $slug = 'prepiska';

    protected static ?int $navigationSort = 3;

    public static function getNavigationLabel(): string
    {
        return PracticeLang::t('growth.messaging.nav');
    }

    public static function getModelLabel(): string
    {
        return PracticeLang::t('growth.messaging.label');
    }

    public static function getPluralModelLabel(): string
    {
        return PracticeLang::t('growth.messaging.nav');
    }

    public static function getNavigationBadge(): ?string
    {
        $unread = Message::query()->where('direction', 'in')->whereNull('read_at')->count();

        return $unread > 0 ? (string) $unread : null;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('last_message_at', 'desc')
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('patientIdentity')->withCount(['messages as unread_count' => fn (Builder $q): Builder => $q->where('direction', 'in')->whereNull('read_at')]))
            ->columns([
                TextColumn::make('client')->label(PracticeLang::t('growth.messaging.client'))
                    ->getStateUsing(fn (MessageThread $t): string => PracticeOptions::patientLabel($t->patientIdentity)),
                TextColumn::make('subject')->label(PracticeLang::t('growth.messaging.subject'))->placeholder('—'),
                TextColumn::make('unread_count')->label(PracticeLang::t('growth.messaging.unread'))->badge()->color(fn (int $state): string => $state > 0 ? 'danger' : 'gray'),
                TextColumn::make('last_message_at')->label(PracticeLang::t('growth.messaging.last_message'))->dateTime('d.m.Y. H:i')->sortable()->placeholder('—'),
                TextColumn::make('status')->badge()->formatStateUsing(fn (string $state): string => PracticeLang::t('growth.messaging.status_'.$state))
                    ->color(fn (string $state): string => $state === 'open' ? 'success' : 'gray'),
            ])
            ->recordActions([ViewAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMessageThreads::route('/'),
            'view' => ViewMessageThread::route('/{record}'),
        ];
    }
}
