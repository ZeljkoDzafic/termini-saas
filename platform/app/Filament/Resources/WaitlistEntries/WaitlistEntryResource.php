<?php

namespace App\Filament\Resources\WaitlistEntries;

use App\Filament\Resources\WaitlistEntries\Pages;
use App\Models\WaitlistEntry;
use BackedEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class WaitlistEntryResource extends Resource
{
    protected static ?string $model = WaitlistEntry::class;
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;
    protected static ?string $navigationLabel = 'Lista čekanja';
    protected static ?string $modelLabel = 'Lista čekanja';

    public static function form(Schema $schema): Schema
    {
        $orgId = auth()->user()?->current_organization_id;
        return $schema->components([
            Hidden::make('organization_id')->default($orgId)->required()->dehydrated(),
            Select::make('client_id')->relationship('client', 'first_name', modifyQueryUsing: fn ($q) => $q->where('organization_id', $orgId))->searchable()->preload()->label('Klijent'),
            Select::make('service_id')->relationship('service', 'name', modifyQueryUsing: fn ($q) => $q->where('organization_id', $orgId))->searchable()->preload()->label('Usluga'),
            Select::make('location_id')->relationship('location', 'name', modifyQueryUsing: fn ($q) => $q->where('organization_id', $orgId))->searchable()->preload()->label('Lokacija'),
            Select::make('staff_profile_id')->relationship('staffProfile', 'display_name', modifyQueryUsing: fn ($q) => $q->where('organization_id', $orgId))->searchable()->preload()->label('Zaposleni'),
            DatePicker::make('desired_date')->label('Željeni datum'),
            TextInput::make('desired_time_hint')->label('Željeno vrijeme (napomena)'),
            Select::make('status')->options(['open'=>'Otvoreno','notified'=>'Obaviješten','booked'=>'Rezervisano','cancelled'=>'Otkazano'])->default('open')->required(),
            Textarea::make('note')->label('Napomena')->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('client.first_name')->label('Klijent')->formatStateUsing(fn ($r) => trim(($r->client?->first_name ?? '').' '.($r->client?->last_name ?? '')) ?: '-'),
            TextColumn::make('service.name')->label('Usluga'),
            TextColumn::make('desired_date')->date('d.m.Y')->label('Datum'),
            TextColumn::make('desired_time_hint')->label('Vrijeme'),
            TextColumn::make('status')->badge(),
        ])->defaultSort('created_at','desc')
        ->recordActions([\Filament\Actions\EditAction::make()])
        ->toolbarActions([\Filament\Actions\BulkActionGroup::make([\Filament\Actions\DeleteBulkAction::make()])]);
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
            'index' => Pages\ListWaitlistEntries::route('/'),
            'create' => Pages\CreateWaitlistEntry::route('/create'),
            'edit' => Pages\EditWaitlistEntry::route('/{record}/edit'),
        ];
    }
}
