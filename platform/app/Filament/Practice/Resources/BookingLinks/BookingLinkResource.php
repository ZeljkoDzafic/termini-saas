<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\BookingLinks;

use App\Filament\Practice\Resources\BookingLinks\Pages\CreateBookingLink;
use App\Filament\Practice\Resources\BookingLinks\Pages\EditBookingLink;
use App\Filament\Practice\Resources\BookingLinks\Pages\ListBookingLinks;
use App\Filament\Practice\Resources\BookingLinks\Schemas\BookingLinkForm;
use App\Filament\Practice\Resources\BookingLinks\Tables\BookingLinksTable;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeNavigationGroup;
use App\Models\BookingLink;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Kratki linkovi i QR kodovi za online zakazivanje po lokaciji i usluzi, sa UTM pracenjem izvora.
 */
class BookingLinkResource extends Resource
{
    protected static ?string $model = BookingLink::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQrCode;

    protected static string|UnitEnum|null $navigationGroup = PracticeNavigationGroup::Schedule;

    protected static ?string $slug = 'linkovi-za-zakazivanje';

    public static function getNavigationLabel(): string
    {
        return PracticeLang::t('growth.links.nav');
    }

    public static function getModelLabel(): string
    {
        return PracticeLang::t('growth.links.label');
    }

    public static function getPluralModelLabel(): string
    {
        return PracticeLang::t('growth.links.nav');
    }

    public static function form(Schema $schema): Schema
    {
        return BookingLinkForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return BookingLinksTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBookingLinks::route('/'),
            'create' => CreateBookingLink::route('/create'),
            'edit' => EditBookingLink::route('/{record}/edit'),
        ];
    }
}
