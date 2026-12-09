<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\ClientSegments\Tables;

use App\Domain\Crm\ClientSegmentResolver;
use App\Filament\Practice\Support\PracticeLang;
use App\Models\ClientSegment;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

final class ClientSegmentsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label(PracticeLang::t('growth.segments.name'))->searchable()->weight('medium'),
                TextColumn::make('size')->label(PracticeLang::t('growth.segments.size'))->badge()
                    ->getStateUsing(fn (ClientSegment $segment): int => app(ClientSegmentResolver::class)->resolve($segment->rules)->count()),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }
}
