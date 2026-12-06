<?php

namespace App\Filament\Resources\StaffSchedules;

use App\Filament\Resources\StaffSchedules\Pages;
use App\Models\StaffSchedule;
use BackedEnum;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TimePicker;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class StaffScheduleResource extends Resource
{
    protected static ?string $model = StaffSchedule::class;
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;
    protected static ?string $navigationLabel = 'Rasporedi';
    protected static ?string $modelLabel = 'Raspored';

    public static function form(Schema $schema): Schema
    {
        $orgId = auth()->user()?->current_organization_id;
        return $schema->components([
            Hidden::make('organization_id')->default($orgId)->required()->dehydrated(),
            Select::make('staff_profile_id')->relationship('staffProfile', 'display_name', modifyQueryUsing: fn ($q) => $q->where('organization_id', $orgId))->required()->searchable()->preload(),
            Select::make('location_id')->relationship('location', 'name', modifyQueryUsing: fn ($q) => $q->where('organization_id', $orgId))->searchable()->preload(),
            Select::make('day_of_week')->options([0=>'Nedjelja',1=>'Ponedjeljak',2=>'Utorak',3=>'Srijeda',4=>'Četvrtak',5=>'Petak',6=>'Subota'])->required(),
            TimePicker::make('starts_at')->required()->seconds(false),
            TimePicker::make('ends_at')->required()->seconds(false),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('staffProfile.display_name')->label('Zaposleni')->sortable()->searchable(),
            TextColumn::make('location.name')->label('Lokacija'),
            TextColumn::make('day_of_week')->label('Dan')->formatStateUsing(fn ($state) => [0=>'Ned',1=>'Pon',2=>'Uto',3=>'Sri',4=>'Čet',5=>'Pet',6=>'Sub'][$state] ?? $state),
            TextColumn::make('starts_at')->label('Od'),
            TextColumn::make('ends_at')->label('Do'),
        ])->recordActions([\Filament\Actions\EditAction::make()])->toolbarActions([\Filament\Actions\BulkActionGroup::make([\Filament\Actions\DeleteBulkAction::make()])]);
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
            'index' => Pages\ListStaffSchedules::route('/'),
            'create' => Pages\CreateStaffSchedule::route('/create'),
            'edit' => Pages\EditStaffSchedule::route('/{record}/edit'),
        ];
    }
}
