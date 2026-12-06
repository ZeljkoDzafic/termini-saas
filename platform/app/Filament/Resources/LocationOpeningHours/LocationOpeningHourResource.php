<?php

namespace App\Filament\Resources\LocationOpeningHours;

use App\Models\LocationOpeningHour;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TimePicker;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class LocationOpeningHourResource extends Resource
{
    protected static ?string $model = LocationOpeningHour::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?string $navigationLabel = 'Radno vrijeme';

    protected static ?string $modelLabel = 'Radno vrijeme';

    public static function form(Schema $schema): Schema
    {
        $orgId = auth()->user()?->current_organization_id;

        return $schema->components([
            Hidden::make('organization_id')->default($orgId)->required()->dehydrated(),
            Select::make('location_id')->relationship('location', 'name', modifyQueryUsing: fn ($q) => $q->where('organization_id', $orgId))->required()->searchable()->preload(),
            Select::make('day_of_week')->options([0 => 'Nedjelja', 1 => 'Ponedjeljak', 2 => 'Utorak', 3 => 'Srijeda', 4 => 'Četvrtak', 5 => 'Petak', 6 => 'Subota'])->required(),
            TimePicker::make('opens_at')->required()->seconds(false),
            TimePicker::make('closes_at')->required()->seconds(false),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('location.name')->label('Lokacija')->searchable(),
            TextColumn::make('day_of_week')->label('Dan')->formatStateUsing(fn ($state) => [0 => 'Ned', 1 => 'Pon', 2 => 'Uto', 3 => 'Sri', 4 => 'Čet', 5 => 'Pet', 6 => 'Sub'][$state] ?? $state)->sortable(),
            TextColumn::make('opens_at')->label('Otvara'),
            TextColumn::make('closes_at')->label('Zatvara'),
        ])->recordActions([EditAction::make()])->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make()])]);
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        $orgId = auth()->user()?->current_organization_id;

        return $orgId ? $query->where('organization_id', $orgId) : $query->whereRaw('1=0');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListLocationOpeningHours::route('/'),
            'create' => Pages\CreateLocationOpeningHour::route('/create'),
            'edit' => Pages\EditLocationOpeningHour::route('/{record}/edit'),
        ];
    }
}
