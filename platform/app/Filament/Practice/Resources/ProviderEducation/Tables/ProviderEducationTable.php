<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\ProviderEducation\Tables;

use App\Enums\VerificationStatus;
use App\Filament\Practice\Support\PracticeLang;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ProviderEducationTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('provider.display_name')
                    ->label(PracticeLang::t('practice.ui.stomatolog'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('education_type')
                    ->label(PracticeLang::t('practice.ui.tip'))
                    ->badge()
                    ->searchable(),
                TextColumn::make('institution')
                    ->label(PracticeLang::t('practice.ui.ustanova'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('qualification')
                    ->label(PracticeLang::t('practice.ui.zvanje'))
                    ->searchable(),
                TextColumn::make('completed_on')
                    ->label(PracticeLang::t('practice.ui.zavrsetak'))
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
                TextColumn::make('display_order')
                    ->label(PracticeLang::t('practice.ui.redoslijed'))
                    ->sortable(),
            ])
            ->defaultSort('display_order')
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
