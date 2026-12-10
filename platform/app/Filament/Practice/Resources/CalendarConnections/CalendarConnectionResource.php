<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\CalendarConnections;

use App\Domain\CalendarSync\CalendarSyncFeature;
use App\Filament\Practice\Resources\CalendarConnections\Pages\ListCalendarConnections;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeNavigationGroup;
use App\Filament\Practice\Support\PracticeOptions;
use App\Models\CalendarConnection;
use App\Support\Tenancy\TenantContext;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Dvosmjerna sinhronizacija sa Google kalendarom pruzaoca. Cijela funkcija je iza feature flag-a
 * (config/calendar_sync.php): dok nije ukljucena (flag + OAuth kredencijali u okruzenju) lista je
 * prazna, a akcija povezivanja nevidljiva.
 */
class CalendarConnectionResource extends Resource
{
    protected static ?string $model = CalendarConnection::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowPath;

    protected static string|UnitEnum|null $navigationGroup = PracticeNavigationGroup::Team;

    protected static ?string $slug = 'kalendar-veze';

    public static function shouldRegisterNavigation(): bool
    {
        return CalendarSyncFeature::googleEnabled();
    }

    public static function getNavigationLabel(): string
    {
        return PracticeLang::t('growth.calendar.google_nav');
    }

    public static function getModelLabel(): string
    {
        return PracticeLang::t('growth.calendar.google_label');
    }

    public static function getPluralModelLabel(): string
    {
        return PracticeLang::t('growth.calendar.google_nav');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('provider')->where('status', '!=', 'disconnected'))
            ->columns([
                TextColumn::make('provider.display_name')->label(PracticeLang::t('growth.calendar.provider'))->weight('medium'),
                TextColumn::make('status')->label(PracticeLang::t('growth.calendar.state'))->badge()
                    ->formatStateUsing(fn (string $state): string => PracticeLang::t('growth.calendar.conn_statuses.'.$state))
                    ->color(fn (string $state): string => $state === 'active' ? 'success' : 'danger'),
                TextColumn::make('last_synced_at')->label(PracticeLang::t('growth.calendar.last_synced'))->dateTime('d.m.Y. H:i')->placeholder('—'),
                TextColumn::make('last_error')->label(PracticeLang::t('growth.calendar.last_error'))->placeholder('—')->wrap(),
            ])
            ->recordActions([
                Action::make('disconnect')
                    ->label(PracticeLang::t('growth.calendar.disconnect'))
                    ->icon('heroicon-o-link-slash')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->authorize('update')
                    ->action(function (CalendarConnection $c): void {
                        // Tokeni se brisu odmah; veze sa dogadjajima ostaju u dnevniku dok se veza ne ukloni.
                        $c->forceFill(['status' => 'disconnected', 'access_token_enc' => null, 'refresh_token_enc' => null, 'token_expires_at' => null])->save();
                        Notification::make()->title(PracticeLang::t('growth.calendar.disconnected_notice'))->success()->send();
                    }),
            ]);
    }

    public static function connectAction(): Action
    {
        return Action::make('connect')
            ->label(PracticeLang::t('growth.calendar.connect_google'))
            ->icon('heroicon-o-link')
            ->visible(fn (): bool => CalendarSyncFeature::googleEnabled())
            ->authorize('create', CalendarConnection::class)
            ->schema([Select::make('provider_id')->label(PracticeLang::t('growth.calendar.provider'))->options(fn (): array => PracticeOptions::providers())->required()])
            ->action(function (array $data) {
                $provider = is_string($data['provider_id'] ?? null) ? $data['provider_id'] : '';
                $org = app(TenantContext::class)->id();

                if ($org === null || ! array_key_exists($provider, PracticeOptions::providers())) {
                    return null;
                }

                return redirect()->to(route('calendar.google.connect', ['organization' => $org, 'provider' => $provider]));
            });
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return ['index' => ListCalendarConnections::route('/')];
    }
}
