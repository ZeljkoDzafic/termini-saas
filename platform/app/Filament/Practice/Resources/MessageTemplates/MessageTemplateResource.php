<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\MessageTemplates;

use App\Filament\Practice\Resources\MessageTemplates\Pages\ManageMessageTemplates;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeNavigationGroup;
use App\Models\MessageTemplate;
use App\Support\Tenancy\TenantContext;
use BackedEnum;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Sabloni poruka (tekst koji osoblje ubacuje u odgovor ili masovnu obavijest).
 */
class MessageTemplateResource extends Resource
{
    protected static ?string $model = MessageTemplate::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static string|UnitEnum|null $navigationGroup = PracticeNavigationGroup::Patients;

    protected static ?string $slug = 'sabloni-poruka';

    protected static ?int $navigationSort = 7;

    public static function getNavigationLabel(): string
    {
        return PracticeLang::t('growth.messaging.templates_nav');
    }

    public static function getModelLabel(): string
    {
        return PracticeLang::t('growth.messaging.templates_label');
    }

    public static function getPluralModelLabel(): string
    {
        return PracticeLang::t('growth.messaging.templates_nav');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label(PracticeLang::t('growth.messaging.template_name'))->required()->maxLength(80),
            Textarea::make('body')->label(PracticeLang::t('growth.messaging.body'))->helperText(PracticeLang::t('growth.messaging.template_hint'))->required()->rows(5)->maxLength(1000),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label(PracticeLang::t('growth.messaging.template_name'))->searchable()->weight('medium'),
                TextColumn::make('body')->label(PracticeLang::t('growth.messaging.body'))->limit(100)->wrap(),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    /**
     * @param  array<mixed>  $data
     * @return array<mixed>
     */
    public static function withTenant(array $data): array
    {
        $data['organization_id'] = app(TenantContext::class)->id();
        $data['created_by_user_id'] = auth()->id();

        return $data;
    }

    public static function createAction(): CreateAction
    {
        return CreateAction::make()->mutateDataUsing(fn (array $data): array => self::withTenant($data));
    }

    public static function getPages(): array
    {
        return ['index' => ManageMessageTemplates::route('/')];
    }
}
