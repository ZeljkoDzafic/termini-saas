<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\PriceItems\Schemas;

use App\Enums\PriceType;
use App\Filament\Practice\Support\BillingPresenter;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeOptions;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

final class PriceItemForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()
                ->columns(2)
                ->schema([
                    TextInput::make('name')
                        ->label(PracticeLang::t('practice.billing.fields.name'))
                        ->required()
                        ->maxLength(160)
                        ->columnSpanFull(),
                    Select::make('service_id')
                        ->label(PracticeLang::t('practice.billing.fields.service'))
                        ->options(fn (): array => PracticeOptions::services())
                        ->searchable(),
                    Select::make('price_type')
                        ->label(PracticeLang::t('practice.billing.fields.price_type'))
                        ->options(BillingPresenter::priceTypeOptions())
                        ->default(PriceType::Fixed->value)
                        ->helperText(PracticeLang::t('practice.billing.helpers.price_type'))
                        ->required()
                        ->live(),
                    TextInput::make('amount_min')
                        ->label(fn (Get $get): string => PracticeLang::t($get('price_type') === PriceType::Range->value ? 'practice.billing.fields.amount_min' : 'practice.billing.fields.amount'))
                        ->numeric()
                        ->minValue(0)
                        ->step('0.01')
                        ->hidden(fn (Get $get): bool => $get('price_type') === PriceType::EstimateAfterExam->value)
                        ->required(fn (Get $get): bool => $get('price_type') !== PriceType::EstimateAfterExam->value),
                    TextInput::make('amount_max')
                        ->label(PracticeLang::t('practice.billing.fields.amount_max'))
                        ->numeric()
                        ->minValue(0)
                        ->step('0.01')
                        ->gte('amount_min')
                        ->visible(fn (Get $get): bool => $get('price_type') === PriceType::Range->value)
                        ->required(fn (Get $get): bool => $get('price_type') === PriceType::Range->value),
                    Select::make('currency')
                        ->label(PracticeLang::t('practice.billing.fields.currency'))
                        ->options(['BAM' => 'KM (BAM)', 'EUR' => 'EUR', 'RSD' => 'RSD', 'MKD' => 'MKD'])
                        ->default('BAM')
                        ->required(),
                    Toggle::make('active')
                        ->label(PracticeLang::t('practice.billing.fields.active'))
                        ->default(true),
                ]),
        ]);
    }

    /**
     * Polja koja tip cijene ne koristi se brisu, da CHECK constraint u bazi uvijek prodje.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function normalize(array $data): array
    {
        $type = $data['price_type'] ?? null;

        if ($type !== PriceType::Range->value) {
            $data['amount_max'] = null;
        }

        if ($type === PriceType::EstimateAfterExam->value) {
            $data['amount_min'] = null;
        }

        return $data;
    }
}
