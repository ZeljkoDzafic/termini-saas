<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\OrganizationPatientRecords\RelationManagers;

use App\Domain\Crm\ClientNoteService;
use App\Filament\Practice\Support\PracticeLang;
use App\Models\ClientNote;
use App\Models\OrganizationPatientRecord;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Interne biljeske o klijentu (sifrovane). Dodaje se samo nova biljeska; izmjene i brisanja nema.
 */
class ClientNotesRelationManager extends RelationManager
{
    protected static string $relationship = 'notes';

    /** Kartoni se gledaju na View stranici; pravo na dodavanje odlucuje policy, ne read-only zastavica. */
    public function isReadOnly(): bool
    {
        return false;
    }

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return PracticeLang::t('growth.crm.notes.title');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Textarea::make('body')->label(PracticeLang::t('growth.crm.notes.body'))->required()->rows(4)->maxLength(4000)->columnSpanFull(),
            Toggle::make('pinned')->label(PracticeLang::t('growth.crm.notes.pinned')),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->emptyStateHeading(PracticeLang::t('growth.crm.notes.empty'))
            ->columns([
                IconColumn::make('pinned')->label(PracticeLang::t('growth.crm.notes.pinned'))->boolean()->trueIcon('heroicon-s-star')->falseIcon(''),
                TextColumn::make('body')->label(PracticeLang::t('growth.crm.notes.body'))->getStateUsing(fn (ClientNote $note): string => $note->body())->wrap(),
                TextColumn::make('author.email')->label(PracticeLang::t('growth.crm.notes.author'))->placeholder('—'),
                TextColumn::make('created_at')->dateTime('d.m.Y. H:i')->sortable(),
            ])
            ->headerActions([
                CreateAction::make()->using(function (array $data, RelationManager $livewire): Model {
                    $record = $livewire->getOwnerRecord();
                    assert($record instanceof OrganizationPatientRecord);

                    return app(ClientNoteService::class)->add($record, is_string($data['body'] ?? null) ? $data['body'] : '', auth()->id() !== null ? (string) auth()->id() : null, ($data['pinned'] ?? false) === true);
                }),
            ]);
    }
}
