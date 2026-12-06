<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\ProviderEducation\Schemas;

use App\Enums\VerificationStatus;
use App\Filament\Practice\Support\PracticeLang;
use App\Models\Provider;
use Carbon\CarbonImmutable;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

/**
 * tasks.md T108. `provider_id` Select je ograničen na stomatologe koji imaju AKTIVAN angažman u
 * trenutnoj organizaciji (`whereHas('engagements', ...)`) — Provider je globalni identitet (nema
 * organization_id), pa ovo ograničenje NIJE automatsko preko global scope-a; mora se eksplicitno
 * primijeniti ovdje, isti `whereHas` obrazac kao Schemas\ProviderLanguageForm i isto obrazloženje
 * kao ProviderEducationResource::getEloquentQuery() i App\Policies\ProviderEducationPolicy.
 *
 * `education_type` je plain text kolona bez DB CHECK-a (db/schema.sql sekcija 02) — nema fiksnog
 * skupa vrijednosti u šemi ni u postojećem kodu, zato ostaje slobodan tekst umjesto izmišljenog
 * Select popisa (isti obrazac i obrazloženje kao `relationship_type`/`role` u
 * ProviderEngagementForm). Certifikati, kursevi i publikacije NE idu ovdje nego u
 * `provider_credentials` (App\Enums\CredentialType, DENTIST-PROFILES.md "Odvojene kolekcije").
 *
 * `verification_status` koristi App\Enums\VerificationStatus (pending/verified/rejected) — isti
 * duh kao `verified` toggle u ProviderLanguageForm: "verified" tek nakon provjere dokaza
 * (`evidence_object_key`), jer DENTIST-PROFILES.md traži da tvrdnje budu povezane sa
 * verifikovanim dokazom.
 */
class ProviderEducationForm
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
                TextInput::make('education_type')
                    ->label(PracticeLang::t('practice.ui.tip_obrazovanja'))
                    ->helperText(PracticeLang::t('practice.ui.npr_degree_specialization_subspecialization'))
                    ->required()
                    ->maxLength(255),
                TextInput::make('institution')
                    ->label(PracticeLang::t('practice.ui.ustanova'))
                    ->required()
                    ->maxLength(255),
                TextInput::make('qualification')
                    ->label(PracticeLang::t('practice.ui.zvanje_kvalifikacija'))
                    ->required()
                    ->maxLength(255),
                TextInput::make('country_code')
                    ->label(PracticeLang::t('practice.ui.sifra_drzave_iso_3166_1_alpha_2'))
                    ->length(2),
                DatePicker::make('started_on')
                    ->label(PracticeLang::t('practice.ui.pocetak')),
                DatePicker::make('completed_on')
                    ->label(PracticeLang::t('practice.ui.zavrsetak')),
                Select::make('verification_status')
                    ->label(PracticeLang::t('practice.ui.status_verifikacije'))
                    ->options([
                        VerificationStatus::Pending->value => PracticeLang::t('practice.ui.na_cekanju'),
                        VerificationStatus::Verified->value => PracticeLang::t('practice.ui.verifikovano'),
                        VerificationStatus::Rejected->value => PracticeLang::t('practice.ui.odbijeno'),
                    ])
                    ->default(VerificationStatus::Pending->value)
                    ->helperText(PracticeLang::t('practice.ui.verifikovano_tek_nakon_provjere_dokaza_tvrdnje_m'))
                    ->required(),
                TextInput::make('evidence_object_key')
                    ->label(PracticeLang::t('practice.ui.dokaz_object_key'))
                    ->maxLength(500),
                TextInput::make('display_order')
                    ->label(PracticeLang::t('practice.ui.redoslijed_prikaza'))
                    ->numeric()
                    ->default(0),
            ]);
    }
}
