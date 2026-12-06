<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\PatientIntakes\Tables;

use App\Domain\Clinical\Patient\PatientIntakeService;
use App\Filament\Practice\Support\PracticeLang;
use App\Models\PatientIntake;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

final class PatientIntakesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('name')
                    ->label(PracticeLang::t('practice.intake.fields.name'))
                    ->getStateUsing(fn (PatientIntake $record): string => PatientIntakeService::name($record))
                    ->weight('semibold'),
                TextColumn::make('location.name')
                    ->label(PracticeLang::t('practice.ui.lokacija')),
                TextColumn::make('created_at')
                    ->label(PracticeLang::t('practice.intake.fields.submitted'))
                    ->since()
                    ->sortable(),
                TextColumn::make('status')
                    ->label(PracticeLang::t('practice.ui.status'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => PracticeLang::t('practice.intake.status.'.$state))
                    ->color(fn (string $state): string => match ($state) {
                        'pending' => 'warning',
                        'accepted' => 'success',
                        default => 'gray',
                    }),
            ])
            ->recordActions([ViewAction::make()])
            ->emptyStateHeading(PracticeLang::t('practice.intake.empty'))
            ->emptyStateDescription(PracticeLang::t('practice.intake.empty_hint'))
            ->emptyStateIcon('heroicon-o-qr-code')
            ->poll('30s');
    }
}
