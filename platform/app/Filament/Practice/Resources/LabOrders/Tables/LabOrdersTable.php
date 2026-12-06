<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\LabOrders\Tables;

use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeOptions;
use App\Models\LabOrder;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

final class LabOrdersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('patientIdentity'))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('code')->label('#')->getStateUsing(fn (LabOrder $record): string => $record->code())->fontFamily('mono'),
                TextColumn::make('patient')->label(PracticeLang::t('practice.ui.pacijent'))->getStateUsing(fn (LabOrder $record): string => PracticeOptions::patientLabel($record->patientIdentity)),
                TextColumn::make('lab_name')->label(PracticeLang::t('practice.lab.fields.lab_name'))->searchable(),
                TextColumn::make('work_type')->label(PracticeLang::t('practice.lab.fields.work_type'))->formatStateUsing(fn (string $state): string => PracticeLang::t('practice.lab.types.'.$state)),
                TextColumn::make('due_date')->label(PracticeLang::t('practice.lab.fields.due_date'))->date('d.m.Y.')->sortable()
                    ->color(fn (LabOrder $record): ?string => $record->due_date !== null && $record->due_date->isPast() && ! in_array($record->status, ['delivered', 'cancelled'], true) ? 'danger' : null),
                TextColumn::make('status')->label(PracticeLang::t('practice.ui.status'))->badge()
                    ->formatStateUsing(fn (string $state): string => PracticeLang::t('practice.lab.status.'.$state))
                    ->color(fn (string $state): string => match ($state) {
                        'ready' => 'success', 'sent' => 'warning', 'cancelled' => 'gray', 'delivered' => 'gray', default => 'info'
                    }),
                TextColumn::make('lab_price')->label(PracticeLang::t('practice.lab.fields.lab_price'))->numeric(2)->placeholder('—')
                    ->summarize(Sum::make()->label(PracticeLang::t('practice.lab.sum'))->numeric(2)),
            ])
            ->filters([
                SelectFilter::make('status')->label(PracticeLang::t('practice.ui.status'))
                    ->options(fn (): array => array_combine(LabOrder::STATUSES, array_map(fn (string $s): string => PracticeLang::t('practice.lab.status.'.$s), LabOrder::STATUSES))),
                SelectFilter::make('lab_name')->label(PracticeLang::t('practice.lab.fields.lab_name'))
                    ->options(fn (): array => LabOrder::query()->distinct()->pluck('lab_name', 'lab_name')->filter(fn (mixed $v): bool => is_string($v))->all()),
            ])
            ->recordActions([ViewAction::make()]);
    }
}
