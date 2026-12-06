<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\ProviderCredentials\Tables;

use App\Enums\CredentialType;
use App\Enums\VerificationStatus;
use App\Filament\Practice\Support\PracticeLang;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ProviderCredentialsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('provider.display_name')
                    ->label(PracticeLang::t('practice.ui.stomatolog'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('credential_type')
                    ->label(PracticeLang::t('practice.ui.tip'))
                    ->badge()
                    ->formatStateUsing(fn (CredentialType $state): string => match ($state) {
                        CredentialType::Certificate => 'Certifikat',
                        CredentialType::Membership => 'Članstvo',
                        CredentialType::Course => 'Kurs/edukacija',
                        CredentialType::Publication => 'Publikacija',
                        CredentialType::Award => 'Nagrada',
                    })
                    ->sortable(),
                TextColumn::make('title')
                    ->label(PracticeLang::t('practice.ui.naziv'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('issuer')
                    ->label(PracticeLang::t('practice.ui.izdavac'))
                    ->placeholder('—')
                    ->searchable(),
                TextColumn::make('issued_on')
                    ->label(PracticeLang::t('practice.ui.izdato'))
                    ->date()
                    ->placeholder('—')
                    ->sortable(),
                TextColumn::make('expires_on')
                    ->label(PracticeLang::t('practice.ui.istice'))
                    ->date()
                    ->placeholder('—')
                    ->sortable(),
                TextColumn::make('verification_status')
                    ->label(PracticeLang::t('practice.ui.verifikacija'))
                    ->badge()
                    ->formatStateUsing(fn (VerificationStatus $state): string => match ($state) {
                        VerificationStatus::Pending => 'Na čekanju',
                        VerificationStatus::Verified => 'Verifikovano',
                        VerificationStatus::Rejected => 'Odbijeno',
                    })
                    ->color(fn (VerificationStatus $state): string => match ($state) {
                        VerificationStatus::Pending => 'warning',
                        VerificationStatus::Verified => 'success',
                        VerificationStatus::Rejected => 'danger',
                    })
                    ->sortable(),
                IconColumn::make('public')
                    ->label(PracticeLang::t('practice.ui.javno'))
                    ->boolean(),
            ])
            ->filters([
                //
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
