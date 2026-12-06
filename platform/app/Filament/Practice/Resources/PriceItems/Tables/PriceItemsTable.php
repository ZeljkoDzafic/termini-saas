<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\PriceItems\Tables;

use App\Filament\Practice\Support\BillingPresenter;
use App\Filament\Practice\Support\PracticeLang;
use App\Models\PriceItem;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

final class PriceItemsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')
                    ->label(PracticeLang::t('practice.billing.fields.name'))
                    ->searchable()
                    ->weight('medium'),
                TextColumn::make('service.name')
                    ->label(PracticeLang::t('practice.billing.fields.service'))
                    ->placeholder('—'),
                TextColumn::make('price')
                    ->label(PracticeLang::t('practice.billing.fields.amount'))
                    ->getStateUsing(fn (PriceItem $record): string => BillingPresenter::priceLabel($record))
                    ->alignEnd(),
                IconColumn::make('active')
                    ->label(PracticeLang::t('practice.billing.fields.active'))
                    ->boolean(),
            ])
            ->filters([
                TernaryFilter::make('active')->label(PracticeLang::t('practice.billing.fields.active')),
            ])
            ->recordActions([EditAction::make()]);
    }
}
