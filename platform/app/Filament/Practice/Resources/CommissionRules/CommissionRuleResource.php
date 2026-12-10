<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\CommissionRules;

use App\Filament\Practice\Resources\CommissionRules\Pages\CreateCommissionRule;
use App\Filament\Practice\Resources\CommissionRules\Pages\EditCommissionRule;
use App\Filament\Practice\Resources\CommissionRules\Pages\ListCommissionRules;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeNavigationGroup;
use App\Filament\Practice\Support\PracticeOptions;
use App\Models\CommissionRule;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Pravila provizija osoblja (spec 004 X14). Pristup: CommissionRulePolicy (billing.manage). Pravilo se
 * ne brise nego deaktivira; obracun ide kroz CommissionCalculator (stranica "Provizije").
 */
class CommissionRuleResource extends Resource
{
    protected static ?string $model = CommissionRule::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedReceiptPercent;

    protected static string|UnitEnum|null $navigationGroup = PracticeNavigationGroup::Billing;

    protected static ?int $navigationSort = 6;

    protected static ?string $slug = 'pravila-provizija';

    public static function getNavigationLabel(): string
    {
        return PracticeLang::t('commissions.rules_nav');
    }

    public static function getModelLabel(): string
    {
        return PracticeLang::t('commissions.rule');
    }

    public static function getPluralModelLabel(): string
    {
        return PracticeLang::t('commissions.rules_nav');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(2)->schema([
                Select::make('provider_id')->label(PracticeLang::t('commissions.provider'))->options(fn (): array => PracticeOptions::providers())->placeholder(PracticeLang::t('commissions.any_provider'))->searchable(),
                Select::make('service_id')->label(PracticeLang::t('commissions.service'))->options(fn (): array => PracticeOptions::services())->placeholder(PracticeLang::t('commissions.any_service'))->searchable(),
                Select::make('type')->label(PracticeLang::t('commissions.type'))->options([
                    'percent' => PracticeLang::t('commissions.type_percent'),
                    'fixed' => PracticeLang::t('commissions.type_fixed'),
                ])->default('percent')->required()->live(),
                TextInput::make('value')->label(PracticeLang::t('commissions.value'))->numeric()->minValue(0)->maxValue(fn (Get $get): int => $get('type') === 'percent' ? 100 : 100000)->step('0.01')->required(),
                Toggle::make('active')->label(PracticeLang::t('commissions.active'))->default(true),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('provider.display_name')->label(PracticeLang::t('commissions.provider'))->placeholder(PracticeLang::t('commissions.any_provider')),
                TextColumn::make('service.name')->label(PracticeLang::t('commissions.service'))->placeholder(PracticeLang::t('commissions.any_service')),
                TextColumn::make('type')->label(PracticeLang::t('commissions.type'))->formatStateUsing(fn (string $state): string => PracticeLang::t('commissions.type_'.$state)),
                TextColumn::make('value')->label(PracticeLang::t('commissions.value'))->alignEnd(),
                IconColumn::make('active')->label(PracticeLang::t('commissions.active'))->boolean(),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCommissionRules::route('/'),
            'create' => CreateCommissionRule::route('/create'),
            'edit' => EditCommissionRule::route('/{record}/edit'),
        ];
    }
}
