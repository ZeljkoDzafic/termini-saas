<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\ProviderCredentials\Schemas;

use App\Enums\CredentialType;
use App\Enums\VerificationStatus;
use App\Filament\Practice\Support\PracticeLang;
use App\Models\Provider;
use Carbon\CarbonImmutable;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

/**
 * tasks.md T108. `provider_id` Select je ograničen na stomatologe koji imaju AKTIVAN angažman u
 * trenutnoj organizaciji (`whereHas('engagements', ...)`) — Provider je globalni identitet (nema
 * organization_id), pa ovo ograničenje NIJE automatsko preko global scope-a; mora se eksplicitno
 * primijeniti ovdje, isti `whereHas` obrazac kao Schemas\ProviderLanguageForm i isto obrazloženje
 * kao ProviderCredentialResource::getEloquentQuery() i App\Policies\ProviderCredentialPolicy.
 *
 * `credential_type` koristi stvarna imena slučajeva App\Enums\CredentialType
 * (certificate/membership/course/publication/award — db/schema.sql CHECK constraint).
 *
 * `public` je samo ŽELJA stomatologa/ordinacije da se credential prikaže javno — javni prikaz
 * traži i `verification_status = verified` (App\Domain\Identity\CredentialVisibility, T108
 * acceptance; DENTIST-PROFILES.md: tvrdnje moraju biti povezane sa verifikovanim dokazom).
 * Toggle zato smije ostati slobodno dostupan ovdje: uključen `public` bez verifikacije NE
 * objavljuje ništa.
 */
class ProviderCredentialForm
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
                Select::make('credential_type')
                    ->label(PracticeLang::t('practice.ui.tip'))
                    ->options([
                        CredentialType::Certificate->value => PracticeLang::t('practice.ui.certifikat'),
                        CredentialType::Membership->value => PracticeLang::t('practice.ui.clanstvo'),
                        CredentialType::Course->value => PracticeLang::t('practice.ui.kurs_edukacija'),
                        CredentialType::Publication->value => PracticeLang::t('practice.ui.publikacija'),
                        CredentialType::Award->value => PracticeLang::t('practice.ui.nagrada'),
                    ])
                    ->required(),
                TextInput::make('title')
                    ->label(PracticeLang::t('practice.ui.naziv'))
                    ->required()
                    ->maxLength(255),
                TextInput::make('issuer')
                    ->label(PracticeLang::t('practice.ui.izdavac'))
                    ->maxLength(255),
                DatePicker::make('issued_on')
                    ->label(PracticeLang::t('practice.ui.izdato')),
                DatePicker::make('expires_on')
                    ->label(PracticeLang::t('practice.ui.istice')),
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
                Toggle::make('public')
                    ->label(PracticeLang::t('practice.ui.prikazi_na_javnom_profilu'))
                    ->helperText(PracticeLang::t('practice.ui.javno_se_prikazuje_samo_ako_je_i_verifikovano_cr'))
                    ->default(false),
            ]);
    }
}
