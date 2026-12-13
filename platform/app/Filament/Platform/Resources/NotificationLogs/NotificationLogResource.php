<?php

declare(strict_types=1);

namespace App\Filament\Platform\Resources\NotificationLogs;

use App\Domain\Platform\SystemStatus;
use App\Enums\NotificationChannel;
use App\Filament\Platform\Resources\NotificationLogs\Pages\ListNotificationLogs;
use App\Filament\Practice\Support\PracticeLang;
use App\Models\NotificationLog;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Platformski pregled svih obavjestenja (preko ordinacija), samo za citanje. Pacijent se NE
 * prikazuje (ni relacija ni identifikator), a greska provajdera se maskira kao u SystemStatus.
 * Tenant scope se uklanja jer platformski panel nema tenant kontekst; notification_log je pod RLS-om (migracija 000307), a
 * `PlatformAdminRlsContext` (platform panel, samo is_platform_admin) otvara politiku `platform_admin_access`; uz to
 * NotificationLogPolicy (is_platform_admin) ostaje odbrana na nivou aplikacije — kao kod recenzija.
 */
class NotificationLogResource extends Resource
{
    protected static ?string $model = NotificationLog::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBellAlert;

    protected static ?int $navigationSort = -5;

    protected static ?string $slug = 'obavjestenja';

    public static function getNavigationLabel(): string
    {
        return PracticeLang::t('platform.obavjestenja');
    }

    public static function getModelLabel(): string
    {
        return PracticeLang::t('platform.m_obavjestenje');
    }

    public static function getPluralModelLabel(): string
    {
        return PracticeLang::t('platform.m_obavjestenja');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScope('tenant')->with('organization');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')->label(PracticeLang::t('platform.vrijeme'))->dateTime('d.m.Y H:i', config()->string('app.display_timezone', 'UTC'))->sortable(),
                TextColumn::make('organization.public_name')->label(PracticeLang::t('platform.biznis'))->searchable(),
                TextColumn::make('channel')
                    ->label(PracticeLang::t('platform.kanal'))
                    ->formatStateUsing(fn (NotificationChannel $state): string => PracticeLang::t(sprintf('platform.ch_%s', $state->value)))
                    ->badge(),
                TextColumn::make('template_key')->label(PracticeLang::t('platform.sablon'))->fontFamily('mono')->size('xs')->searchable(),
                TextColumn::make('status')
                    ->label(PracticeLang::t('platform.status'))
                    ->formatStateUsing(fn (NotificationLog $record, string $state): string => $record->delivered_at !== null
                        ? PracticeLang::t('platform.isporuceno')
                        : PracticeLang::t(sprintf('platform.status_%s', in_array($state, ['sent', 'failed'], true) ? $state : 'queued')))
                    ->badge()
                    ->color(fn (NotificationLog $record, string $state): string => match (true) {
                        $record->delivered_at !== null => 'success',
                        $state === 'failed' => 'danger',
                        $state === 'sent' => 'info',
                        default => 'gray',
                    }),
                TextColumn::make('delivered_at')->label(PracticeLang::t('platform.isporuceno_u'))->dateTime('d.m. H:i', config()->string('app.display_timezone', 'UTC'))->placeholder('-'),
                TextColumn::make('error')
                    ->label(PracticeLang::t('platform.greska'))
                    ->formatStateUsing(fn (?string $state): string => SystemStatus::maskError((string) $state))
                    ->size('xs')
                    ->wrap()
                    ->placeholder('-'),
            ])
            ->filters([
                SelectFilter::make('channel')
                    ->label(PracticeLang::t('platform.kanal'))
                    ->placeholder(PracticeLang::t('platform.svi_kanali'))
                    ->options(collect(NotificationChannel::cases())->mapWithKeys(fn (NotificationChannel $c): array => [$c->value => PracticeLang::t(sprintf('platform.ch_%s', $c->value))])->all()),
                SelectFilter::make('status')
                    ->label(PracticeLang::t('platform.status'))
                    ->placeholder(PracticeLang::t('platform.svi_statusi'))
                    ->options([
                        'queued' => PracticeLang::t('platform.status_queued'),
                        'sent' => PracticeLang::t('platform.status_sent'),
                        'failed' => PracticeLang::t('platform.status_failed'),
                    ]),
                SelectFilter::make('organization_id')
                    ->label(PracticeLang::t('platform.biznis'))
                    ->relationship('organization', 'public_name')
                    ->searchable(),
                Filter::make('last_24h')
                    ->label(PracticeLang::t('platform.isporuka_24h'))
                    ->query(fn (Builder $q): Builder => $q->where('created_at', '>=', now()->subDay())),
            ])
            ->recordActions([])
            ->toolbarActions([]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListNotificationLogs::route('/'),
        ];
    }
}
