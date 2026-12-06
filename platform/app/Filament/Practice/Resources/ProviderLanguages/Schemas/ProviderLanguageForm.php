<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\ProviderLanguages\Schemas;

use App\Enums\LanguageProficiency;
use App\Filament\Practice\Support\PracticeLang;
use App\Models\Provider;
use App\Support\Languages\LanguageLabel;
use Carbon\CarbonImmutable;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rules\Unique;

/**
 * tasks.md T1101 (provider strana). `provider_id` Select je ograničen na stomatologe koji imaju
 * AKTIVAN angažman u trenutnoj organizaciji (`whereHas('engagements', ...)`) — Provider je
 * globalni identitet (nema organization_id), pa ovo ograničenje NIJE automatsko preko global
 * scope-a kao `location_id` u LocationLanguageForm (Location::BelongsToTenant); mora se
 * eksplicitno primijeniti ovdje, isti `whereHas` obrazac kao
 * App\Filament\Practice\Resources\ProviderProfiles\Schemas\ProviderProfileForm (identičan problem
 * za App\Models\ProviderProfile) i isto obrazloženje kao
 * ProviderLanguageResource::getEloquentQuery() i App\Policies\ProviderLanguagePolicy.
 *
 * `language_code` je Select popunjen iz App\Domain\Directory\Languages\Iso6391Languages preko
 * LanguageLabel::options() — NIKAD slobodan tekst, isti razlog kao LocationLanguageForm
 * (SpokenLanguageService::setProviderLanguage baca izuzetak na nevalidan kod, a javni profil
 * očekuje stvaran ISO 639-1 kod). `unique` pravilo sprječava duplikat istog jezika kod istog
 * stomatologa (db/schema.sql UNIQUE (provider_id, language_code)).
 *
 * `proficiency` koristi stvarna imena slučajeva App\Enums\LanguageProficiency
 * (native/fluent/professional/basic, LANGUAGES-I18N.md).
 *
 * `verified`/`evidence_object_key` prate T1103 distinkciju samodeklarisano-vs-verifikovano
 * (App\Domain\Directory\Languages\LanguageVerificationService — javni label eksplicitno razlikuje
 * ova dva stanja). `evidence_object_key` je vidljiv samo kad je `verified` uključen, jer bez
 * ijednog dokaza nema šta da se čuva.
 *
 * `public` kontroliše da li se jezik uopšte prikazuje na javnom profilu
 * (PublicProfileService::presentProvider filtrira `ProviderLanguage::$public`).
 */
class ProviderLanguageForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('provider_id')
                    ->label(PracticeLang::t('practice.ui.stomatolog'))
                    ->options(fn (): array => Provider::query()
                        ->whereHas('engagements', function (Builder $query): void {
                            $today = CarbonImmutable::now()->toDateString();

                            $query->where('starts_on', '<=', $today)
                                ->where(function (Builder $inner) use ($today): void {
                                    $inner->whereNull('ends_on')->orWhere('ends_on', '>=', $today);
                                });
                        })
                        ->orderBy('display_name')
                        ->pluck('display_name', 'id')
                        ->all())
                    ->searchable()
                    ->required(),
                Select::make('language_code')
                    ->label(PracticeLang::t('practice.ui.jezik'))
                    ->options(LanguageLabel::options())
                    ->searchable()
                    ->required()
                    ->unique(
                        table: 'provider_languages',
                        column: 'language_code',
                        ignoreRecord: true,
                        modifyRuleUsing: function (Unique $rule, Get $get): Unique {
                            $providerId = $get('provider_id');

                            return $rule->where('provider_id', is_scalar($providerId) ? (string) $providerId : '');
                        },
                    )
                    ->validationMessages([
                        'unique' => 'Ovaj stomatolog već ima ovaj jezik dodan.',
                    ]),
                Select::make('proficiency')
                    ->label(PracticeLang::t('practice.ui.nivo_znanja'))
                    ->options([
                        LanguageProficiency::Native->value => PracticeLang::t('practice.ui.maternji'),
                        LanguageProficiency::Fluent->value => PracticeLang::t('practice.ui.tecno'),
                        LanguageProficiency::Professional->value => PracticeLang::t('practice.ui.profesionalno'),
                        LanguageProficiency::Basic->value => PracticeLang::t('practice.ui.osnovno'),
                    ])
                    ->required(),
                Toggle::make('verified')
                    ->label(PracticeLang::t('practice.ui.verifikovano'))
                    ->helperText(PracticeLang::t('practice.ui.ukljuceno_tek_nakon_provjere_dokaza_npr_sertifik'))
                    ->live()
                    ->default(false),
                TextInput::make('evidence_object_key')
                    ->label(PracticeLang::t('practice.ui.dokaz_object_key'))
                    ->visible(fn (Get $get): bool => (bool) $get('verified'))
                    ->maxLength(500),
                Toggle::make('public')
                    ->label(PracticeLang::t('practice.ui.prikazi_na_javnom_profilu'))
                    ->default(true),
            ]);
    }
}
