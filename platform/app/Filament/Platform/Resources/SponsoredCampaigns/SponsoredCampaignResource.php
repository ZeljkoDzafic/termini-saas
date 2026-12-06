<?php

declare(strict_types=1);

namespace App\Filament\Platform\Resources\SponsoredCampaigns;

use App\Filament\Platform\Resources\SponsoredCampaigns\Pages\CreateSponsoredCampaign;
use App\Filament\Platform\Resources\SponsoredCampaigns\Pages\EditSponsoredCampaign;
use App\Filament\Platform\Resources\SponsoredCampaigns\Pages\ListSponsoredCampaigns;
use App\Filament\Platform\Resources\SponsoredCampaigns\Schemas\SponsoredCampaignForm;
use App\Filament\Platform\Resources\SponsoredCampaigns\Tables\SponsoredCampaignsTable;
use App\Filament\Practice\Support\PracticeLang;
use App\Models\SponsoredCampaign;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * tasks.md T505 (T005 Platform panel "moderacija"/komercijalni bullet): sponzorisane kampanje su
 * platformski, ne ordinacijski, instrument — platform admin ih direktno upravlja preko svih
 * organizacija. `SponsoredCampaign` koristi `BelongsToTenant` (tenant-scoped model), ali Platform
 * panel nema aktivan TenantContext — `getEloquentQuery()` mora ukloniti "tenant" global scope, isti
 * obrazac i isto obrazloženje kao App\Filament\Platform\Resources\Reviews\ReviewResource
 * (sponsored_campaigns takodje nije RLS-pokrivena tabela, db/schema.sql sekcija 13 je ne navodi).
 */
class SponsoredCampaignResource extends Resource
{
    public static function getNavigationLabel(): string
    {
        return PracticeLang::t('platform.sponzorisane_kampanje');
    }

    protected static ?string $model = SponsoredCampaign::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMegaphone;

    public static function form(Schema $schema): Schema
    {
        return SponsoredCampaignForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return SponsoredCampaignsTable::configure($table);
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
            'index' => ListSponsoredCampaigns::route('/'),
            'create' => CreateSponsoredCampaign::route('/create'),
            'edit' => EditSponsoredCampaign::route('/{record}/edit'),
        ];
    }
}
