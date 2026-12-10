<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\Reviews;

use App\Enums\ReviewStatus;
use App\Filament\Practice\Resources\Reviews\Pages\ListReviews;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeNavigationGroup;
use App\Models\Review;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Recenzije klijenata poslije termina, iz ugla biznisa: pregled, javni odgovor i prijava platformi.
 * Biznis NE moze sakriti ni izmijeniti recenziju — moderaciju radi platforma (Platform panel), jer bi
 * inace verifikovane recenzije izgubile smisao.
 */
class ReviewResource extends Resource
{
    protected static ?string $model = Review::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedStar;

    protected static string|UnitEnum|null $navigationGroup = PracticeNavigationGroup::Patients;

    protected static ?string $slug = 'recenzije';

    protected static ?int $navigationSort = 4;

    public static function getNavigationLabel(): string
    {
        return PracticeLang::t('growth.reviews.nav');
    }

    public static function getModelLabel(): string
    {
        return PracticeLang::t('growth.reviews.label');
    }

    public static function getPluralModelLabel(): string
    {
        return PracticeLang::t('growth.reviews.nav');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('rating')->label(PracticeLang::t('growth.reviews.rating'))->sortable()->formatStateUsing(fn (int $state): string => str_repeat('★', $state)),
                TextColumn::make('comment')->label(PracticeLang::t('growth.reviews.comment'))->wrap()->limit(160)->placeholder('—'),
                TextColumn::make('status')->label(PracticeLang::t('growth.reviews.status'))->badge()
                    ->formatStateUsing(fn (ReviewStatus $state): string => PracticeLang::t('growth.reviews.statuses.'.$state->value))
                    ->color(fn (ReviewStatus $state): string => match ($state) {
                        ReviewStatus::Published => 'success',
                        ReviewStatus::Pending => 'gray',
                        default => 'danger',
                    }),
                TextColumn::make('business_reply')->label(PracticeLang::t('growth.reviews.business_reply'))->wrap()->limit(120)->placeholder('—')->toggleable(),
                IconColumn::make('flagged_at')->label(PracticeLang::t('growth.reviews.flagged'))->boolean()->getStateUsing(fn (Review $r): bool => $r->flagged_at !== null),
                TextColumn::make('created_at')->label(PracticeLang::t('growth.reviews.date'))->dateTime('d.m.Y.')->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->label(PracticeLang::t('growth.reviews.status'))
                    ->options(array_combine(ReviewStatus::values(), array_map(fn (string $s): string => PracticeLang::t('growth.reviews.statuses.'.$s), ReviewStatus::values()))),
            ])
            ->recordActions([
                Action::make('reply')
                    ->label(PracticeLang::t('growth.reviews.reply'))
                    ->icon('heroicon-o-chat-bubble-left-right')
                    ->authorize('reply')
                    ->visible(fn (Review $r): bool => $r->status === ReviewStatus::Published)
                    ->fillForm(fn (Review $r): array => ['business_reply' => $r->business_reply])
                    ->schema([Textarea::make('business_reply')->label(PracticeLang::t('growth.reviews.business_reply'))->required()->rows(4)->maxLength(1000)])
                    ->action(function (Review $r, array $data): void {
                        $reply = is_string($data['business_reply'] ?? null) ? trim($data['business_reply']) : '';
                        $r->forceFill(['business_reply' => $reply !== '' ? $reply : null, 'business_reply_at' => $reply !== '' ? now() : null])->save();
                        Notification::make()->title(PracticeLang::t('growth.reviews.saved'))->success()->send();
                    }),
                Action::make('flag')
                    ->label(PracticeLang::t('growth.reviews.flag'))
                    ->icon('heroicon-o-flag')
                    ->color('gray')
                    ->authorize('flag')
                    ->visible(fn (Review $r): bool => $r->flagged_at === null)
                    ->schema([Textarea::make('flag_reason')->label(PracticeLang::t('growth.reviews.flag_reason'))->required()->rows(3)->maxLength(500)])
                    ->action(function (Review $r, array $data): void {
                        $r->forceFill(['flagged_at' => now(), 'flag_reason' => is_string($data['flag_reason'] ?? null) ? trim($data['flag_reason']) : null])->save();
                        Notification::make()->title(PracticeLang::t('growth.reviews.flagged_notice'))->success()->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListReviews::route('/')];
    }
}
