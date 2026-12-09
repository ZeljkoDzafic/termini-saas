<?php

declare(strict_types=1);

namespace App\Filament\Platform\Resources\Reviews\Tables;

use App\Enums\ReviewStatus;
use App\Filament\Practice\Support\PracticeLang;
use App\Models\Review;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ReviewsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('organization.public_name')
                    ->label(PracticeLang::t('platform.biznis'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('rating')
                    ->label(PracticeLang::t('platform.ocjena'))
                    ->sortable(),
                IconColumn::make('verified_visit')
                    ->label(PracticeLang::t('platform.potvrdjena_posjeta'))
                    ->boolean(),
                TextColumn::make('comment')
                    ->label(PracticeLang::t('platform.komentar'))
                    ->limit(60)
                    ->placeholder('—'),
                TextColumn::make('status')
                    ->label(PracticeLang::t('platform.status'))
                    ->badge()
                    ->color(fn (ReviewStatus $state): string => match ($state) {
                        ReviewStatus::Published => 'success',
                        ReviewStatus::Rejected, ReviewStatus::Removed => 'danger',
                        ReviewStatus::Pending => 'gray',
                    }),
                IconColumn::make('flagged_at')
                    ->label(PracticeLang::t('growth.reviews.flagged'))
                    ->boolean()
                    ->getStateUsing(fn (Review $record): bool => $record->flagged_at !== null)
                    ->tooltip(fn (Review $record): ?string => $record->flag_reason),
                TextColumn::make('created_at')
                    ->label(PracticeLang::t('platform.kreirana'))
                    ->dateTime()
                    ->sortable(),
            ])
            ->filters([
                Filter::make('flagged')
                    ->label(PracticeLang::t('growth.reviews.flagged'))
                    ->query(fn (Builder $query): Builder => $query->whereNotNull('flagged_at')),
                SelectFilter::make('status')
                    ->label(PracticeLang::t('platform.status'))
                    ->options(array_combine(ReviewStatus::values(), ReviewStatus::values())),
            ])
            ->recordActions([
                Action::make('publish')
                    ->label(PracticeLang::t('platform.objavi'))
                    ->icon('heroicon-o-check')
                    ->color('success')
                    ->requiresConfirmation()
                    ->hidden(fn (Review $record): bool => $record->status === ReviewStatus::Published)
                    ->action(function (Review $record): void {
                        $record->update(['status' => ReviewStatus::Published, 'published_at' => now()]);

                        Notification::make()->title(PracticeLang::t('platform.recenzija_objavljena'))->success()->send();
                    }),
                Action::make('remove')
                    ->label(PracticeLang::t('platform.ukloni'))
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->hidden(fn (Review $record): bool => $record->status === ReviewStatus::Removed)
                    ->action(function (Review $record): void {
                        $record->update(['status' => ReviewStatus::Removed]);

                        Notification::make()->title(PracticeLang::t('platform.recenzija_uklonjena'))->danger()->send();
                    }),
            ]);
    }
}
