<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\Encounters\Schemas;

use App\Domain\Clinical\Shared\EncryptedBinary;
use App\Filament\Practice\Support\PracticeLang;
use App\Models\Location;
use App\Models\OrganizationPatientRecord;
use App\Models\Provider;
use Carbon\CarbonImmutable;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * tasks.md T204. `organization_id` namjerno NIJE polje na formi — puni se iz TenantContext u
 * Pages\CreateEncounter preko App\Domain\Clinical\Record\EncounterService::open(), isti obrazac
 * kao Locations\Schemas\LocationForm. `status`/`signed_at` NISU izlozeni na formi — Ustav §4:
 * potpisivanje ide iskljucivo kroz servisni sloj, nikad kroz slobodno biranje statusa na formi
 * (ovaj resurs namjerno ne gradi "Potpisi" akciju za Encounter — vidi klasni komentar
 * EncounterResource — pa polje statusa ostaje 'draft' dok se ne doda taj poseban radni tok).
 *
 * `patient_identity_id` Select je ogranicen na pacijente sa POSTOJECIM kartonom u trenutnoj
 * organizaciji (App\Models\OrganizationPatientRecord, BelongsToTenant) — PatientIdentity je
 * globalni identitet bez organization_id (AGENTS.md "Najvaznija arhitekturna cinjenica"), pa se
 * lista NE gradi direktno nad PatientIdentity (to bi procurilo pacijente drugih ordinacija).
 * legal_name_enc je sifrovan (bytea) — labela se dekriptuje ovdje preko EncryptedBinary, nikad se
 * ne prikazuje sirov ciphertext (isto pravilo kao ClinicalNotes\Schemas\ClinicalNoteForm sadrzaj
 * biljeske).
 *
 * `provider_id` Select je ogranicen na stomatologe sa AKTIVNIM angazmanom u trenutnoj organizaciji
 * — isti `whereHas('engagements', ...)` obrazac kao
 * ProviderLanguages\Schemas\ProviderLanguageForm (Provider je globalni identitet, ogranicenje nije
 * automatsko preko global scope-a).
 */
class EncounterForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(PracticeLang::t('practice.ui.susret'))
                    ->columns(2)
                    ->schema([
                        Select::make('patient_identity_id')
                            ->label(PracticeLang::t('practice.ui.pacijent'))
                            ->options(fn (): array => self::patientOptions())
                            ->searchable()
                            ->required()
                            ->columnSpanFull(),
                        Select::make('provider_id')
                            ->label(PracticeLang::t('practice.ui.stomatolog_autor'))
                            ->options(fn (): array => self::providerOptions())
                            ->searchable()
                            ->required(),
                        Select::make('location_id')
                            ->label(PracticeLang::t('practice.ui.lokacija'))
                            ->options(fn (): array => Location::query()->orderBy('name')->pluck('name', 'id')->all())
                            ->searchable(),
                        DateTimePicker::make('started_at')
                            ->label(PracticeLang::t('practice.ui.pocetak_posjete'))
                            ->native(false)
                            ->seconds(false)
                            ->required(),
                        DateTimePicker::make('ended_at')
                            ->label(PracticeLang::t('practice.ui.kraj_posjete'))
                            ->native(false)
                            ->seconds(false)
                            ->after('started_at')
                            ->helperText(PracticeLang::t('practice.ui.opciono_dok_je_susret_u_toku')),
                    ]),
            ]);
    }

    /**
     * @return array<string, string>
     */
    private static function patientOptions(): array
    {
        return OrganizationPatientRecord::query()
            ->with('patientIdentity')
            ->get()
            ->mapWithKeys(function (OrganizationPatientRecord $record): array {
                $identity = $record->patientIdentity;
                $name = $identity !== null ? EncryptedBinary::decrypt($identity->legal_name_enc) : null;
                $label = $name
                    ?? $record->local_record_number
                    ?? sprintf('Pacijent %s', Str::limit($record->patient_identity_id, 8, ''));

                return [$record->patient_identity_id => $label];
            })
            ->all();
    }

    /**
     * @return array<string, string>
     */
    private static function providerOptions(): array
    {
        $today = CarbonImmutable::now()->toDateString();

        return Provider::query()
            ->whereHas('engagements', function (Builder $query) use ($today): void {
                $query->where('starts_on', '<=', $today)
                    ->where(function (Builder $inner) use ($today): void {
                        $inner->whereNull('ends_on')->orWhere('ends_on', '>=', $today);
                    });
            })
            ->orderBy('display_name')
            ->get()
            ->mapWithKeys(fn (Provider $provider): array => [$provider->id => $provider->display_name])
            ->all();
    }
}
