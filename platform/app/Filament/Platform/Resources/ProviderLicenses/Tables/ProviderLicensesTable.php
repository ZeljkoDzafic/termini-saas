<?php

declare(strict_types=1);

namespace App\Filament\Platform\Resources\ProviderLicenses\Tables;

use App\Enums\LicenseStatus;
use App\Filament\Practice\Support\PracticeLang;
use App\Models\ProviderLicense;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;

/**
 * tasks.md T107: platform admin verifikuje/odbija licencu. Nikad ne prikazuje sirov
 * `license_number_enc`/`_hash` — samo `public_number_mask` (isto ograničenje kao svaki drugi
 * enkriptovani identifikator u ovom kodu, vidi App\Domain\Clinical\Shared\EncryptedBinary).
 */
class ProviderLicensesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('provider.display_name')
                    ->label(PracticeLang::t('platform.pruzalac'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('regulator_name')
                    ->label(PracticeLang::t('platform.regulator'))
                    ->searchable(),
                TextColumn::make('country_code')
                    ->label(PracticeLang::t('platform.drzava')),
                TextColumn::make('public_number_mask')
                    ->label(PracticeLang::t('platform.broj_licence_maskiran'))
                    ->placeholder('—'),
                TextColumn::make('status')
                    ->label(PracticeLang::t('platform.status'))
                    ->badge()
                    ->color(fn (LicenseStatus $state): string => match ($state) {
                        LicenseStatus::Verified => 'success',
                        LicenseStatus::Rejected, LicenseStatus::Suspended => 'danger',
                        LicenseStatus::Expired => 'warning',
                        LicenseStatus::Pending => 'gray',
                    }),
                TextColumn::make('expires_on')
                    ->label(PracticeLang::t('platform.istice'))
                    ->date()
                    ->color(fn (ProviderLicense $record): ?string => $record->expires_on !== null && $record->expires_on->isPast() ? 'danger' : null),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(PracticeLang::t('platform.status'))
                    ->options(array_combine(LicenseStatus::values(), LicenseStatus::values())),
            ])
            ->recordActions([
                Action::make('verify')
                    ->label(PracticeLang::t('platform.verifikuj'))
                    ->icon('heroicon-o-check-badge')
                    ->color('success')
                    ->requiresConfirmation()
                    ->visible(fn (): bool => (bool) Auth::user()?->is_platform_admin)
                    ->hidden(fn (ProviderLicense $record): bool => $record->status === LicenseStatus::Verified)
                    ->action(function (ProviderLicense $record): void {
                        $record->update([
                            'status' => LicenseStatus::Verified,
                            'verified_by' => Auth::id(),
                            'verified_at' => now(),
                        ]);

                        Notification::make()->title(PracticeLang::t('platform.licenca_verifikovana'))->success()->send();
                    }),
                Action::make('reject')
                    ->label(PracticeLang::t('platform.odbij'))
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->visible(fn (): bool => (bool) Auth::user()?->is_platform_admin)
                    ->hidden(fn (ProviderLicense $record): bool => $record->status === LicenseStatus::Rejected)
                    ->action(function (ProviderLicense $record): void {
                        $record->update([
                            'status' => LicenseStatus::Rejected,
                            'verified_by' => Auth::id(),
                            'verified_at' => now(),
                        ]);

                        Notification::make()->title(PracticeLang::t('platform.licenca_odbijena'))->danger()->send();
                    }),
            ]);
    }
}
