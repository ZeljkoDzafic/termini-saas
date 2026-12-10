<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\BulkMessages;

use App\Domain\Messaging\BulkMessageService;
use App\Filament\Practice\Resources\BulkMessages\Pages\ManageBulkMessages;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeNavigationGroup;
use App\Models\BulkMessage;
use App\Models\ClientSegment;
use App\Models\MessageTemplate;
use BackedEnum;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * Masovna obavijest segmentu klijenata. Salje se SAMO klijentima sa pristankom za marketing i samo
 * kroz kanale koje su odobrili; poslana obavijest se ne mijenja ni brise.
 */
class BulkMessageResource extends Resource
{
    protected static ?string $model = BulkMessage::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMegaphone;

    protected static string|UnitEnum|null $navigationGroup = PracticeNavigationGroup::Patients;

    protected static ?string $slug = 'masovne-obavijesti';

    protected static ?int $navigationSort = 8;

    public static function getNavigationLabel(): string
    {
        return PracticeLang::t('growth.messaging.bulk_nav');
    }

    public static function getModelLabel(): string
    {
        return PracticeLang::t('growth.messaging.bulk_label');
    }

    public static function getPluralModelLabel(): string
    {
        return PracticeLang::t('growth.messaging.bulk_nav');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('segment_id')->label(PracticeLang::t('growth.messaging.bulk_segment'))->helperText(PracticeLang::t('growth.messaging.bulk_hint'))
                ->options(fn (): array => ClientSegment::query()->orderBy('name')->pluck('name', 'id')->all())->required(),
            Select::make('template')->label(PracticeLang::t('growth.messaging.template'))->live()
                ->options(fn (): array => MessageTemplate::query()->orderBy('name')->pluck('name', 'id')->all())
                ->afterStateUpdated(function (?string $state, Set $set): void {
                    $template = $state !== null ? MessageTemplate::query()->find($state) : null;

                    if ($template instanceof MessageTemplate) {
                        $set('body', $template->body);
                    }
                }),
            Textarea::make('body')->label(PracticeLang::t('growth.messaging.body'))->required()->rows(5)->maxLength(1000)
                ->helperText(function (Get $get): ?string {
                    $segment = is_string($get('segment_id')) ? ClientSegment::query()->find($get('segment_id')) : null;

                    return $segment instanceof ClientSegment ? PracticeLang::t('growth.messaging.bulk_recipients').': '.app(BulkMessageService::class)->audience($segment)->count() : null;
                }),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('body')->label(PracticeLang::t('growth.messaging.body'))->limit(80)->wrap(),
                TextColumn::make('status')->label(PracticeLang::t('growth.messaging.bulk_status'))->badge()->formatStateUsing(fn (string $state): string => PracticeLang::t('growth.messaging.bulk_statuses.'.$state)),
                TextColumn::make('recipients')->label(PracticeLang::t('growth.messaging.bulk_recipients')),
                TextColumn::make('sent')->label(PracticeLang::t('growth.messaging.bulk_sent')),
                TextColumn::make('failed')->label(PracticeLang::t('growth.messaging.bulk_failed')),
                TextColumn::make('created_at')->dateTime('d.m.Y. H:i')->sortable(),
            ]);
    }

    public static function createAction(): CreateAction
    {
        return CreateAction::make()
            ->requiresConfirmation()
            ->modalDescription(PracticeLang::t('growth.messaging.bulk_confirm'))
            ->using(function (array $data): Model {
                $segment = ClientSegment::query()->whereKey(is_string($data['segment_id'] ?? null) ? $data['segment_id'] : '')->firstOrFail();
                $bulk = app(BulkMessageService::class)->queue($segment, is_string($data['body'] ?? null) ? $data['body'] : '', auth()->id() !== null ? (string) auth()->id() : null);
                Notification::make()->title(PracticeLang::t('growth.messaging.bulk_queued'))->success()->send();

                return $bulk;
            });
    }

    public static function getPages(): array
    {
        return ['index' => ManageBulkMessages::route('/')];
    }
}
