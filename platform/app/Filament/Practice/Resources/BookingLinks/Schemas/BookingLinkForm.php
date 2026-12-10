<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\BookingLinks\Schemas;

use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeOptions;
use App\Models\Service;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

final class BookingLinkForm
{
    private const string UTM_RULE = 'regex:/^[A-Za-z0-9_.+ -]{1,100}$/';

    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(2)->schema([
                TextInput::make('label')->label(PracticeLang::t('growth.links.fields.label'))->required()->maxLength(120)->columnSpanFull(),
                Select::make('location_id')->label(PracticeLang::t('growth.links.fields.location'))
                    ->options(fn (): array => PracticeOptions::locations())
                    ->default(fn (): ?string => PracticeOptions::defaultLocationId())
                    ->required()
                    ->disabledOn('edit')
                    ->dehydrated(),
                Select::make('service_id')->label(PracticeLang::t('growth.links.fields.service'))
                    ->helperText(PracticeLang::t('growth.links.hints.service'))
                    ->options(fn (): array => Service::query()->where('public', true)->orderBy('name')->pluck('name', 'id')->all())
                    ->placeholder(PracticeLang::t('growth.links.fields.all_services'))
                    ->disabledOn('edit')
                    ->dehydrated(),
                TextInput::make('utm_source')->label(PracticeLang::t('growth.links.fields.utm_source'))->helperText(PracticeLang::t('growth.links.hints.utm'))->rule(self::UTM_RULE)->maxLength(100),
                TextInput::make('utm_medium')->label(PracticeLang::t('growth.links.fields.utm_medium'))->rule(self::UTM_RULE)->maxLength(100),
                TextInput::make('utm_campaign')->label(PracticeLang::t('growth.links.fields.utm_campaign'))->rule(self::UTM_RULE)->maxLength(100),
                Toggle::make('active')->label(PracticeLang::t('growth.links.fields.active'))->default(true),
            ]),
        ]);
    }
}
