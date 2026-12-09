<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\ServicePackages\Schemas;

use App\Filament\Practice\Support\PracticeLang;
use App\Models\Service;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * Ponuda paketa. `organization_id` nije polje na formi (puni ga CreateServicePackage iz TenantContext).
 * Cijena i broj termina nakon prodaje se ne mijenjaju na prodanim paketima (snapshot u client_packages).
 */
final class ServicePackageForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(2)->schema([
                TextInput::make('name')->label(PracticeLang::t('practice.packages.fields.name'))->required()->maxLength(160)->columnSpanFull(),
                Select::make('service_id')
                    ->label(PracticeLang::t('practice.packages.fields.service'))
                    ->options(fn (): array => Service::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->placeholder(PracticeLang::t('practice.packages.fields.any_service'))
                    ->searchable(),
                TextInput::make('sessions')->label(PracticeLang::t('practice.packages.fields.sessions'))->numeric()->integer()->minValue(2)->maxValue(100)->required(),
                TextInput::make('price')->label(PracticeLang::t('practice.packages.fields.price'))->numeric()->minValue(0.01)->step('0.01')->required(),
                Select::make('currency')->label(PracticeLang::t('practice.packages.fields.currency'))->options(['BAM' => 'KM', 'EUR' => 'EUR', 'RSD' => 'RSD', 'MKD' => 'MKD'])->default('BAM')->required(),
                TextInput::make('validity_days')->label(PracticeLang::t('practice.packages.fields.validity_days'))->helperText(PracticeLang::t('practice.packages.hints.validity_days'))->numeric()->integer()->minValue(1)->maxValue(3650),
                Toggle::make('active')->label(PracticeLang::t('practice.packages.fields.active'))->default(true),
            ]),
        ]);
    }
}
