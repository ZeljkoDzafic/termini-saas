<?php

declare(strict_types=1);

namespace App\Filament\Platform\Resources\Subscriptions;

use App\Filament\Platform\Resources\Subscriptions\Pages\ListSubscriptions;
use App\Filament\Platform\Resources\Subscriptions\Tables\SubscriptionsTable;
use App\Filament\Practice\Support\PracticeLang;
use App\Models\Subscription;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * P2-03: upravljanje pretplatama biznisa u platform panelu (plan, probni period, status). Pretplata
 * je tenant-owned model, pa se tenant scope namjerno zaobilazi (platform admin radi PREKO biznisa);
 * jedina odbrana je SubscriptionPolicy (samo `is_platform_admin`).
 */
class SubscriptionResource extends Resource
{
    public static function getNavigationLabel(): string
    {
        return PracticeLang::t('platform.pretplate');
    }

    public static function getModelLabel(): string
    {
        return PracticeLang::t('platform.m_pretplata');
    }

    public static function getPluralModelLabel(): string
    {
        return PracticeLang::t('platform.m_pretplate');
    }

    protected static ?string $model = Subscription::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCreditCard;

    public static function table(Table $table): Table
    {
        return SubscriptionsTable::configure($table);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScope('tenant');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSubscriptions::route('/'),
        ];
    }
}
