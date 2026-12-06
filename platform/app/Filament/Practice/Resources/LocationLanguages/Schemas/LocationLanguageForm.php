<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\LocationLanguages\Schemas;

use App\Filament\Practice\Support\PracticeLang;
use App\Models\Location;
use App\Support\Languages\LanguageLabel;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Validation\Rules\Unique;

/**
 * tasks.md T1101. `organization_id` namjerno NIJE polje na formi — CreateLocationLanguage ga
 * puni iz TenantContext (isti obrazac kao Locations\Pages\CreateLocation). `location_id` Select
 * je automatski ogranicen na lokacije trenutne organizacije: Location::BelongsToTenant global
 * scope filtrira opcije bez dodatne provjere ovdje (isti obrazac kao Resources\Schemas\ResourceForm).
 *
 * `language_code` je Select popunjen iz App\Domain\Directory\Languages\Iso6391Languages — NIKAD
 * slobodan tekst, jer SpokenLanguageService::setLocationLanguage baca izuzetak na nevalidan kod i
 * javna pretraga (LanguageFilter/PracticeSearchService) ocekuje stvaran ISO 639-1 kod.
 *
 * `location_languages` nema `proficiency` kolonu (za razliku od `provider_languages`) — ima
 * `staff_available` (bool): da li osoblje na toj lokaciji trenutno stvarno govori taj jezik,
 * vidi App\Models\LocationLanguage.
 */
class LocationLanguageForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('location_id')
                    ->label(PracticeLang::t('practice.ui.lokacija'))
                    ->options(fn (): array => Location::query()->pluck('name', 'id')->all())
                    ->searchable()
                    ->required(),
                Select::make('language_code')
                    ->label(PracticeLang::t('practice.ui.jezik'))
                    ->options(LanguageLabel::options())
                    ->searchable()
                    ->required()
                    ->unique(
                        table: 'location_languages',
                        column: 'language_code',
                        ignoreRecord: true,
                        modifyRuleUsing: function (Unique $rule, Get $get): Unique {
                            $locationId = $get('location_id');

                            return $rule->where('location_id', is_scalar($locationId) ? (string) $locationId : '');
                        },
                    )
                    ->validationMessages([
                        'unique' => 'Ova lokacija vec ima ovaj jezik dodan.',
                    ]),
                Toggle::make('staff_available')
                    ->label(PracticeLang::t('practice.ui.osoblje_trenutno_govori_ovaj_jezik'))
                    ->default(true),
            ]);
    }
}
