<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\CalendarFeedTokens;

use App\Domain\CalendarSync\CalendarFeedTokenService;
use App\Filament\Practice\Resources\CalendarFeedTokens\Pages\ListCalendarFeedTokens;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeNavigationGroup;
use App\Filament\Practice\Support\PracticeOptions;
use App\Models\CalendarFeedToken;
use App\Models\Provider;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * ICS feed po pruzaocu iza tajnog, opozivog tokena: pretplata u Google/Apple/Outlook kalendaru. Token se
 * prikaze jednom pri izdavanju (u bazi je samo hash); opoziv je trenutan.
 */
class CalendarFeedTokenResource extends Resource
{
    protected static ?string $model = CalendarFeedToken::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static string|UnitEnum|null $navigationGroup = PracticeNavigationGroup::Team;

    protected static ?string $slug = 'kalendar-linkovi';

    public static function getNavigationLabel(): string
    {
        return PracticeLang::t('growth.calendar.nav');
    }

    public static function getModelLabel(): string
    {
        return PracticeLang::t('growth.calendar.label');
    }

    public static function getPluralModelLabel(): string
    {
        return PracticeLang::t('growth.calendar.nav');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('provider'))
            ->columns([
                TextColumn::make('provider.display_name')->label(PracticeLang::t('growth.calendar.provider'))->weight('medium'),
                TextColumn::make('label')->label(PracticeLang::t('growth.calendar.link_label')),
                TextColumn::make('state')->label(PracticeLang::t('growth.calendar.state'))->badge()
                    ->getStateUsing(fn (CalendarFeedToken $t): string => PracticeLang::t($t->isActive() ? 'growth.calendar.active' : 'growth.calendar.revoked'))
                    ->color(fn (CalendarFeedToken $t): string => $t->isActive() ? 'success' : 'gray'),
                TextColumn::make('last_used_at')->label(PracticeLang::t('growth.calendar.last_used'))->dateTime('d.m.Y. H:i')->placeholder(PracticeLang::t('growth.calendar.never_used')),
                TextColumn::make('created_at')->dateTime('d.m.Y.')->sortable(),
            ])
            ->recordActions([
                Action::make('revoke')
                    ->label(PracticeLang::t('growth.calendar.revoke'))
                    ->icon('heroicon-o-no-symbol')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->authorize('update')
                    ->visible(fn (CalendarFeedToken $t): bool => $t->isActive())
                    ->action(function (CalendarFeedToken $t): void {
                        app(CalendarFeedTokenService::class)->revoke($t, auth()->id() !== null ? (string) auth()->id() : null);
                        Notification::make()->title(PracticeLang::t('growth.calendar.revoked_notice'))->success()->send();
                    }),
            ]);
    }

    public static function issueAction(): Action
    {
        return Action::make('issue')
            ->label(PracticeLang::t('growth.calendar.issue'))
            ->icon('heroicon-o-plus')
            ->authorize('create', CalendarFeedToken::class)
            ->schema([
                Select::make('provider_id')->label(PracticeLang::t('growth.calendar.provider'))->options(fn (): array => PracticeOptions::providers())->required(),
                TextInput::make('label')->label(PracticeLang::t('growth.calendar.link_label'))->default(fn (): string => PracticeLang::t('growth.calendar.default_label'))->required()->maxLength(80),
            ])
            ->action(function (array $data): void {
                $provider = Provider::query()->find(is_string($data['provider_id'] ?? null) ? $data['provider_id'] : '');

                if (! $provider instanceof Provider || ! array_key_exists($provider->id, PracticeOptions::providers())) {
                    return;
                }

                [, $plain] = app(CalendarFeedTokenService::class)->issue($provider, is_string($data['label'] ?? null) ? $data['label'] : '', auth()->id() !== null ? (string) auth()->id() : null);

                Notification::make()
                    ->title(PracticeLang::t('growth.calendar.issued_title'))
                    ->body(PracticeLang::t('growth.calendar.issued_body', ['url' => CalendarFeedTokenService::url($plain)]))
                    ->success()
                    ->persistent()
                    ->send();
            });
    }

    public static function getPages(): array
    {
        return ['index' => ListCalendarFeedTokens::route('/')];
    }
}
