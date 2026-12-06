<?php

namespace App\Filament\Resources\TimeOffs;

use App\Filament\Resources\TimeOffs\Pages;
use App\Models\TimeOff;
use BackedEnum;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class TimeOffResource extends Resource
{
    protected static ?string $model = TimeOff::class;
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;
    protected static ?string $navigationLabel = 'Odsustva';
    protected static ?string $modelLabel = 'Odsustvo';

    public static function form(Schema $schema): Schema
    {
        $orgId = auth()->user()?->current_organization_id;
        return $schema->components([
            Hidden::make('organization_id')->default($orgId)->required()->dehydrated(),
            Select::make('staff_profile_id')->relationship('staffProfile', 'display_name', modifyQueryUsing: fn ($q) => $q->where('organization_id', $orgId))->label('Zaposleni (prazno = svi)')->searchable()->preload(),
            Select::make('location_id')->relationship('location', 'name', modifyQueryUsing: fn ($q) => $q->where('organization_id', $orgId))->label('Lokacija')->searchable()->preload(),
            DateTimePicker::make('starts_at')->required()->seconds(false),
            DateTimePicker::make('ends_at')->required()->seconds(false),
            TextInput::make('reason')->label('Razlog'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('staffProfile.display_name')->label('Zaposleni')->default('Svi'),
            TextColumn::make('location.name')->label('Lokacija')->default('Sve'),
            TextColumn::make('starts_at')->dateTime('d.m.Y H:i')->sortable(),
            TextColumn::make('ends_at')->dateTime('d.m.Y H:i')->sortable(),
            TextColumn::make('reason')->label('Razlog')->limit(30),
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
            'index' => Pages\ListTimeOffs::route('/'),
            'create' => Pages\CreateTimeOff::route('/create'),
            'edit' => Pages\EditTimeOff::route('/{record}/edit'),
        ];
    }
}
