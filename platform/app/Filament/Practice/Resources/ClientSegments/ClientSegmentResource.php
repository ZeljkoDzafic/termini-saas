<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\ClientSegments;

use App\Filament\Practice\Resources\ClientSegments\Pages\CreateClientSegment;
use App\Filament\Practice\Resources\ClientSegments\Pages\EditClientSegment;
use App\Filament\Practice\Resources\ClientSegments\Pages\ListClientSegments;
use App\Filament\Practice\Resources\ClientSegments\Schemas\ClientSegmentForm;
use App\Filament\Practice\Resources\ClientSegments\Tables\ClientSegmentsTable;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeNavigationGroup;
use App\Models\ClientSegment;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Segmenti klijenata (oznake, posjete, neaktivnost, nedolasci, bodovi, rodjendan, pristanak) kao
 * osnova za masovne obavijesti i kampanje. Pravila: Domain\Crm\ClientSegmentResolver.
 */
class ClientSegmentResource extends Resource
{
    protected static ?string $model = ClientSegment::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static string|UnitEnum|null $navigationGroup = PracticeNavigationGroup::Patients;

    protected static ?string $slug = 'segmenti-klijenata';

    protected static ?int $navigationSort = 5;

    public static function getNavigationLabel(): string
    {
        return PracticeLang::t('growth.segments.nav');
    }

    public static function getModelLabel(): string
    {
        return PracticeLang::t('growth.segments.label');
    }

    public static function getPluralModelLabel(): string
    {
        return PracticeLang::t('growth.segments.nav');
    }

    public static function form(Schema $schema): Schema
    {
        return ClientSegmentForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ClientSegmentsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListClientSegments::route('/'),
            'create' => CreateClientSegment::route('/create'),
            'edit' => EditClientSegment::route('/{record}/edit'),
        ];
    }
}
