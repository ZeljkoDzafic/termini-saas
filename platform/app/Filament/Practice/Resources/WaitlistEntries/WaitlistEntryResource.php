<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\WaitlistEntries;

use App\Domain\Clinical\Shared\EncryptedBinary;
use App\Domain\Scheduling\WaitlistService;
use App\Enums\WaitlistStatus;
use App\Filament\Practice\Resources\WaitlistEntries\Pages\ListWaitlistEntries;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeNavigationGroup;
use App\Models\WaitlistEntry;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Lista cekanja: ko ceka koju uslugu, trenutna ponuda oslobodjenog termina (slot, rok, da li je
 * poruka dostavljena). Ulazak se ne brise nego se uklanja sa liste (status cancelled).
 */
class WaitlistEntryResource extends Resource
{
    protected static ?string $model = WaitlistEntry::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static string|UnitEnum|null $navigationGroup = PracticeNavigationGroup::Schedule;

    protected static ?string $slug = 'lista-cekanja';

    public static function getNavigationLabel(): string
    {
        return PracticeLang::t('growth.waitlist.nav');
    }

    public static function getModelLabel(): string
    {
        return PracticeLang::t('growth.waitlist.label');
    }

    public static function getPluralModelLabel(): string
    {
        return PracticeLang::t('growth.waitlist.nav');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at')
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['patientIdentity', 'service']))
            ->columns([
                TextColumn::make('client')->label(PracticeLang::t('growth.waitlist.client'))
                    ->getStateUsing(fn (WaitlistEntry $e): ?string => EncryptedBinary::decrypt($e->patientIdentity?->legal_name_enc)),
                TextColumn::make('service.name')->label(PracticeLang::t('growth.waitlist.service')),
                TextColumn::make('status')->label(PracticeLang::t('growth.waitlist.status'))->badge()
                    ->formatStateUsing(fn (WaitlistStatus $state): string => PracticeLang::t('growth.waitlist.statuses.'.$state->value))
                    ->color(fn (WaitlistStatus $state): string => match ($state) {
                        WaitlistStatus::Offered => 'warning',
                        WaitlistStatus::Booked => 'success',
                        WaitlistStatus::Waiting => 'gray',
                        default => 'danger',
                    }),
                TextColumn::make('offered_slot')->label(PracticeLang::t('growth.waitlist.offered_time'))->placeholder('—')
                    ->getStateUsing(fn (WaitlistEntry $e): ?string => $e->offered_slot?->start?->format('d.m.Y. H:i')),
                TextColumn::make('offer_expires_at')->label(PracticeLang::t('growth.waitlist.offer_expires'))->dateTime('d.m.Y. H:i')->placeholder('—'),
                IconColumn::make('offer_notified')->label(PracticeLang::t('growth.waitlist.not_notified'))
                    ->boolean()->visible(true),
            ])
            ->filters([
                SelectFilter::make('status')->label(PracticeLang::t('growth.waitlist.status'))
                    ->options(array_combine(WaitlistStatus::values(), array_map(fn (string $s): string => PracticeLang::t('growth.waitlist.statuses.'.$s), WaitlistStatus::values()))),
            ])
            ->recordActions([
                Action::make('cancel')
                    ->label(PracticeLang::t('growth.waitlist.cancel'))
                    ->icon('heroicon-o-x-mark')
                    ->color('gray')
                    ->requiresConfirmation()
                    ->authorize('update')
                    ->visible(fn (WaitlistEntry $e): bool => in_array($e->status, [WaitlistStatus::Waiting, WaitlistStatus::Offered], true))
                    ->action(fn (WaitlistEntry $e) => app(WaitlistService::class)->cancel($e)),
            ]);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return ['index' => ListWaitlistEntries::route('/')];
    }
}
