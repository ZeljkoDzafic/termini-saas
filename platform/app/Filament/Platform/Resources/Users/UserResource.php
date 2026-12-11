<?php

declare(strict_types=1);

namespace App\Filament\Platform\Resources\Users;

use App\Filament\Platform\Resources\Users\Pages\ListUsers;
use App\Filament\Practice\Support\PracticeLang;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Korisnici platforme: e-posta, jezik, clanstva u ordinacijama (ordinacija + uloga), da li je
 * platformski administrator. Nema pacijentskih podataka: pacijentski identitet je u
 * patient_identities i ovdje se ne spaja. Jedina izmjena je dvostepena prijava po korisniku
 * (User::setMfaMode(): po zadanom / uvijek / iskljucena).
 */
class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static ?int $navigationSort = -4;

    protected static ?string $slug = 'korisnici';

    public static function getNavigationLabel(): string
    {
        return PracticeLang::t('platform.korisnici');
    }

    public static function getModelLabel(): string
    {
        return PracticeLang::t('platform.m_korisnik');
    }

    public static function getPluralModelLabel(): string
    {
        return PracticeLang::t('platform.m_korisnici');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['organizationMemberships.organization']);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('email')->label(PracticeLang::t('platform.email'))->searchable()->copyable(),
                TextColumn::make('memberships')
                    ->label(PracticeLang::t('platform.clanstva'))
                    ->state(fn (User $record): array => $record->organizationMemberships
                        ->map(fn (OrganizationMembership $m): string => ($m->organization instanceof Organization ? $m->organization->public_name : '?').' · '.__('signup.roles.'.$m->role))
                        ->values()
                        ->all())
                    ->badge()
                    ->color('gray')
                    ->placeholder('-'),
                TextColumn::make('locale')->label(PracticeLang::t('platform.jezik'))->badge()->color('gray'),
                IconColumn::make('is_platform_admin')->label(PracticeLang::t('platform.platformski_admin'))->boolean(),
                TextColumn::make('mfa_mode')
                    ->label(PracticeLang::t('platform.mfa'))
                    ->state(fn (User $record): string => $record->mfaMode())
                    ->formatStateUsing(fn (string $state): string => self::mfaLabel($state))
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        User::MFA_ALWAYS => 'success',
                        User::MFA_OFF => 'danger',
                        default => 'gray',
                    }),
                TextColumn::make('created_at')->label(PracticeLang::t('platform.registrovan'))->dateTime('d.m.Y', config()->string('app.display_timezone', 'UTC'))->sortable(),
            ])
            ->filters([
                TernaryFilter::make('is_platform_admin')->label(PracticeLang::t('platform.platformski_admin')),
            ])
            ->recordActions([
                Action::make('mfa')
                    ->label(PracticeLang::t('platform.mfa'))
                    ->icon(Heroicon::OutlinedShieldCheck)
                    ->fillForm(fn (User $record): array => ['mode' => $record->mfaMode()])
                    ->schema([
                        Radio::make('mode')
                            ->label(PracticeLang::t('platform.mfa'))
                            ->options([
                                User::MFA_DEFAULT => self::mfaLabel(User::MFA_DEFAULT),
                                User::MFA_ALWAYS => self::mfaLabel(User::MFA_ALWAYS),
                                User::MFA_OFF => self::mfaLabel(User::MFA_OFF),
                            ])
                            ->required(),
                    ])
                    ->action(function (User $record, array $data): void {
                        $record->setMfaMode(is_string($data['mode'] ?? null) ? $data['mode'] : User::MFA_DEFAULT);
                        Notification::make()->title(PracticeLang::t('platform.mfa_sacuvano'))->success()->send();
                    }),
            ])
            ->toolbarActions([]);
    }

    public static function mfaLabel(string $mode): string
    {
        return match ($mode) {
            User::MFA_ALWAYS => PracticeLang::t('platform.mfa_uvijek'),
            User::MFA_OFF => PracticeLang::t('platform.mfa_iskljucena'),
            default => PracticeLang::t('platform.mfa_po_zadanom'),
        };
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUsers::route('/'),
        ];
    }
}
