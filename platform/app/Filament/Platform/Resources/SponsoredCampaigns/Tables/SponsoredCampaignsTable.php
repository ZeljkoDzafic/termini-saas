<?php

declare(strict_types=1);

namespace App\Filament\Platform\Resources\SponsoredCampaigns\Tables;

use App\Filament\Practice\Support\PracticeLang;
use App\Models\SponsoredCampaign;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class SponsoredCampaignsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('organization.public_name')
                    ->label(PracticeLang::t('platform.ordinacija'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('location.name')
                    ->label(PracticeLang::t('platform.lokacija'))
                    ->placeholder(PracticeLang::t('platform.sve_lokacije')),
                TextColumn::make('disclosure_label')
                    ->label(PracticeLang::t('platform.oznaka')),
                TextColumn::make('budget')
                    ->label(PracticeLang::t('platform.budzet'))
                    ->money('BAM'),
                TextColumn::make('period')
                    ->label(PracticeLang::t('platform.period'))
                    ->getStateUsing(function (SponsoredCampaign $record): string {
                        $start = $record->period->start?->format('d.m.Y H:i') ?? '…';
                        $end = $record->period->end?->format('d.m.Y H:i') ?? '…';

                        return "{$start} – {$end}";
                    }),
                IconColumn::make('active')
                    ->label(PracticeLang::t('platform.aktivna'))
                    ->boolean(),
            ])
            ->filters([
                //
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
