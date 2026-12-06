<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\TreatmentPlans\Schemas;

use App\Domain\Clinical\Shared\EncryptedBinary;
use App\Filament\Practice\Support\PracticeLang;
use App\Models\PatientIdentity;
use App\Models\Provider;
use Carbon\CarbonImmutable;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * tasks.md T206. Create i Edit imaju NAMJERNO razlicite seme (isti obrazac kao
 * OrganizationPatientRecordForm::configureCreate/configureEdit):
 *
 *  - configureCreate(): pacijent/autor/susret se biraju JEDNOM pri kreiranju — Pages
 *    \CreateTreatmentPlan sastavlja ova polja u poziv App\Domain\Clinical\TreatmentPlan
 *    \TreatmentPlanService::propose(), nikad direktan `TreatmentPlan::create()`.
 *  - configureEdit(): SAMO sadrzajna polja (naziv/opis) — Pages\EditTreatmentPlan ih provodi kroz
 *    App\Domain\Clinical\Record\VersionedRecordService::update() (dozvoljeno samo dok je
 *    record_status='draft', Ustav §4). Pacijent/autor/status/plan-workflow se NE mijenjaju ovdje:
 *    workflow status ide kroz Tables\TreatmentPlansTable tranzicione akcije
 *    (TreatmentPlanService::transition()), a sadrzajna korekcija vec potpisanog plana ide kroz
 *    "Revidiraj" akciju (TreatmentPlanService::revise()).
 *
 * `description_note` je virtuelno polje (TreatmentPlan.description je jsonb) — sastavlja se u
 * `['note' => ...]` u Pages\CreateTreatmentPlan/Pages\EditTreatmentPlan, isti obrazac kao
 * LocationClosureForm public_message_{jezik} polja.
 */
final class TreatmentPlanForm
{
    public static function configureCreate(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(PracticeLang::t('practice.ui.plan_terapije'))
                    ->columns(2)
                    ->schema([
                        Select::make('patient_identity_id')
                            ->label(PracticeLang::t('practice.ui.pacijent'))
                            ->options(fn (): array => self::patientOptions())
                            ->searchable()
                            ->required(),
                        Select::make('author_provider_id')
                            ->label(PracticeLang::t('practice.ui.autor_stomatolog'))
                            ->options(fn (): array => self::providerOptions())
                            ->searchable()
                            ->required(),
                        TextInput::make('title')
                            ->label(PracticeLang::t('practice.ui.naziv_plana'))
                            ->required()
                            ->maxLength(255)
                            ->columnSpanFull(),
                        Textarea::make('description_note')
                            ->label(PracticeLang::t('practice.ui.opis'))
                            ->rows(4)
                            ->columnSpanFull(),
                        TextInput::make('estimate')
                            ->label(PracticeLang::t('practice.plan_estimate.label'))
                            ->helperText(PracticeLang::t('practice.plan_estimate.hint'))
                            ->numeric()
                            ->minValue(0)
                            ->step('0.01'),
                    ]),
            ]);
    }

    public static function configureEdit(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(PracticeLang::t('practice.ui.sadrzaj_plana'))
                    ->description(PracticeLang::t('practice.ui.pacijent_autor_i_status_se_ovdje_ne_mijenjaju_st'))
                    ->schema([
                        TextInput::make('title')
                            ->label(PracticeLang::t('practice.ui.naziv_plana'))
                            ->required()
                            ->maxLength(255),
                        Textarea::make('description_note')
                            ->label(PracticeLang::t('practice.ui.opis'))
                            ->rows(4),
                        TextInput::make('estimate')
                            ->label(PracticeLang::t('practice.plan_estimate.label'))
                            ->helperText(PracticeLang::t('practice.plan_estimate.hint'))
                            ->numeric()
                            ->minValue(0)
                            ->step('0.01'),
                        DateTimePicker::make('created_at')
                            ->label(PracticeLang::t('practice.ui.kreirano'))
                            ->native(false)
                            ->seconds(false)
                            ->disabled(),
                    ]),
            ]);
    }

    /**
     * Opcije padajuce liste pacijenata: samo pacijenti sa AKTIVNIM
     * App\Models\PracticeRelationship u trenutnoj organizaciji (care_relationship faktor iz
     * App\Support\Authorization\AccessEvaluator — vidi klasni komentar te klase), isti uslov koji
     * TreatmentPlanPolicy/ProcedurePolicy provjeravaju za pojedinacan zapis preko `view()`/
     * `update()`. Global scope na PracticeRelationship (BelongsToTenant) filtrira po organizaciji
     * automatski i unutar ove whereHas relacije.
     *
     * @return array<string, string>
     */
    public static function patientOptions(): array
    {
        return PatientIdentity::query()
            ->whereHas('practiceRelationships', fn ($query) => $query->where('status', 'active'))
            ->get()
            ->mapWithKeys(fn (PatientIdentity $patient): array => [
                $patient->id => self::patientLabel($patient),
            ])
            ->all();
    }

    private static function patientLabel(PatientIdentity $patient): string
    {
        $name = EncryptedBinary::decrypt($patient->legal_name_enc);

        return $name !== null && $name !== '' ? $name : ('Pacijent '.substr($patient->id, 0, 8));
    }

    /**
     * Opcije padajuce liste stomatologa: samo App\Models\Provider koji imaju AKTIVAN
     * App\Models\ProviderEngagement u trenutnoj organizaciji (period starts_on/ends_on obuhvata
     * danas) — isti uslov kao App\Filament\Practice\Resources\ProviderProfiles
     * \ProviderProfileResource::getEloquentQuery().
     *
     * @return array<string, string>
     */
    public static function providerOptions(): array
    {
        $today = CarbonImmutable::now()->toDateString();

        return Provider::query()
            ->whereHas('engagements', function ($query) use ($today): void {
                $query->where('starts_on', '<=', $today)
                    ->where(function ($inner) use ($today): void {
                        $inner->whereNull('ends_on')->orWhere('ends_on', '>=', $today);
                    });
            })
            ->orderBy('display_name')
            ->get()
            ->mapWithKeys(fn (Provider $provider): array => [$provider->id => $provider->display_name])
            ->all();
    }
}
