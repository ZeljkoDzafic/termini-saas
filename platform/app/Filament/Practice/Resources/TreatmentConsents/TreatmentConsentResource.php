<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\TreatmentConsents;

use App\Filament\Practice\Resources\TreatmentConsents\Pages\CreateTreatmentConsent;
use App\Filament\Practice\Resources\TreatmentConsents\Pages\ListTreatmentConsents;
use App\Filament\Practice\Resources\TreatmentConsents\Pages\ViewTreatmentConsent;
use App\Filament\Practice\Resources\TreatmentConsents\Schemas\TreatmentConsentForm;
use App\Filament\Practice\Resources\TreatmentConsents\Tables\TreatmentConsentsTable;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeNavigationGroup;
use App\Models\TreatmentConsent;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Informisane saglasnosti potpisane prstom (spec 002 PX-17).
 */
class TreatmentConsentResource extends Resource
{
    protected static ?string $model = TreatmentConsent::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPencilSquare;

    protected static string|UnitEnum|null $navigationGroup = PracticeNavigationGroup::Patients;

    protected static ?int $navigationSort = 6;

    protected static ?string $slug = 'saglasnosti';

    public static function getNavigationLabel(): string
    {
        return PracticeLang::t('practice.consent.nav');
    }

    public static function getModelLabel(): string
    {
        return PracticeLang::t('practice.consent.label');
    }

    public static function getPluralModelLabel(): string
    {
        return PracticeLang::t('practice.consent.nav');
    }

    public static function form(Schema $schema): Schema
    {
        return TreatmentConsentForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return TreatmentConsentsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTreatmentConsents::route('/'),
            'create' => CreateTreatmentConsent::route('/create'),
            'view' => ViewTreatmentConsent::route('/{record}'),
        ];
    }
}
