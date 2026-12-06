<?php

declare(strict_types=1);

namespace App\Filament\Platform\Resources\Reviews;

use App\Filament\Platform\Resources\Reviews\Pages\ListReviews;
use App\Filament\Platform\Resources\Reviews\Tables\ReviewsTable;
use App\Filament\Practice\Support\PracticeLang;
use App\Models\Review;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * tasks.md T504/T505 (moderacija, T005 Platform panel bullet): platform-wide pregled recenzija
 * preko SVIH organizacija — namjerno NIJE Practice panel resurs, ordinacija ne smije sama
 * moderirati (sakriti) sopstvene loše recenzije, to bi poništilo svrhu verifikovane recenzije
 * (spec.md US-09).
 *
 * `getEloquentQuery()` mora ukloniti `Review::BelongsToTenant` "tenant" global scope — Platform
 * panel nema aktivan TenantContext (platform admin nije član nijedne organizacije), pa bi
 * podrazumijevani upit bacio MissingTenantContextException. `reviews` NIJE RLS-pokrivena tabela
 * (db/schema.sql sekcija 13 je ne navodi), pa uklanjanje global scope-a ovdje ne zaobilazi nijednu
 * stvarnu liniju odbrane — App\Policies\ReviewPolicy (is_platform_admin) ostaje jedina odbrana,
 * kao i za App\Filament\Platform\Resources\Organizations.
 *
 * Nema Create/Edit stranicu namjerno — sadržaj recenzije (ocjena, komentar) pišе pacijent preko
 * App\Domain\Marketplace\ReviewService, platforma ga ne uređuje, samo mijenja `status` kroz akcije
 * u ReviewsTable (vidi App\Policies\ReviewPolicy komentar).
 */
class ReviewResource extends Resource
{
    public static function getNavigationLabel(): string
    {
        return PracticeLang::t('platform.recenzije');
    }

    public static function getModelLabel(): string
    {
        return PracticeLang::t('platform.m_recenzija');
    }

    public static function getPluralModelLabel(): string
    {
        return PracticeLang::t('platform.m_recenzije');
    }

    protected static ?string $model = Review::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedStar;

    public static function table(Table $table): Table
    {
        return ReviewsTable::configure($table);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScope('tenant');
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListReviews::route('/'),
        ];
    }
}
