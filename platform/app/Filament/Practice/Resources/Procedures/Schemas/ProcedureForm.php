<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\Procedures\Schemas;

use App\Domain\Clinical\Odontogram\Jaw;
use App\Domain\Clinical\Odontogram\ToothScopeType;
use App\Domain\Clinical\Odontogram\ToothSurface;
use App\Domain\Clinical\Shared\EncryptedBinary;
use App\Enums\Dentition;
use App\Filament\Practice\Support\PracticeLang;
use App\Models\PatientIdentity;
use App\Models\Provider;
use App\Models\TreatmentPlan;
use Carbon\CarbonImmutable;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

/**
 * tasks.md T206 / spec.md US-04: procedura moze referencirati zub (tooth_event_id preko
 * ToothScope), plan terapije (treatment_plan_id) ili nijedno — `reference_mode` je virtuelno
 * polje (nije kolona) koje bira izmedju ta tri oblika i uslovno prikazuje odgovarajuca
 * pod-polja (isti "radio + reactive show/hide" obrazac kao ostali virtuelni obrasci u ovom
 * kodu). Pages\CreateProcedure sastavlja ova polja u poziv App\Domain\Clinical\TreatmentPlan
 * \ProcedureService::createForScope() (oblik "zub") ili ::create() (oblik "plan"/"nijedno").
 *
 * Oblik "zub" DODATNO dozvoljava opciono `treatment_plan_id` (createForScope() prima i jedno i
 * drugo istovremeno — procedura vezana za konkretan zub MOŽE biti i dio šireg plana terapije).
 *
 * Create i Edit imaju NAMJERNO razlicite seme, isti obrazac kao TreatmentPlanForm: Edit ima samo
 * sadrzajna polja (tekst/sifra/vrijeme) jer se zub/plan-referenca ne mijenja nakon kreiranja
 * (Pages\EditProcedure ide kroz VersionedRecordService::update(), draft-only, Ustav §4).
 */
final class ProcedureForm
{
    /** @return array<string, string> */
    public static function dentitionOptions(): array
    {
        return [
            Dentition::Permanent->value => 'Stalni zubi',
            Dentition::Primary->value => 'Mliječni zubi',
        ];
    }

    /** @return array<string, string> */
    public static function jawOptions(): array
    {
        return [
            Jaw::Upper->value => 'Gornja vilica',
            Jaw::Lower->value => 'Donja vilica',
            Jaw::Full->value => 'Cijela usta',
        ];
    }

    /** @return array<string, string> */
    public static function surfaceOptions(): array
    {
        return [
            ToothSurface::Mesial->value => 'Mezijalna',
            ToothSurface::Occlusal->value => 'Okluzalna',
            ToothSurface::Distal->value => 'Distalna',
            ToothSurface::Buccal->value => 'Bukalna',
            ToothSurface::Lingual->value => 'Lingvalna',
            ToothSurface::Incisal->value => 'Incizalna',
        ];
    }

    /** @return array<string, string> */
    public static function scopeTypeOptions(): array
    {
        return [
            ToothScopeType::Tooth->value => 'Jedan zub',
            ToothScopeType::Surface->value => 'Zub + površina',
            ToothScopeType::Region->value => 'Regija (kvadrant)',
            ToothScopeType::Jaw->value => 'Vilica',
        ];
    }

    /** @return array<int, string> */
    public static function quadrantOptions(?string $dentitionValue): array
    {
        $quadrants = $dentitionValue === Dentition::Primary->value ? [5, 6, 7, 8] : [1, 2, 3, 4];

        return collect($quadrants)->mapWithKeys(fn (int $q): array => [$q => "Kvadrant {$q}"])->all();
    }

    public static function configureCreate(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(PracticeLang::t('practice.ui.procedura'))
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
                        TextInput::make('procedure_text')
                            ->label(PracticeLang::t('practice.ui.opis_procedure'))
                            ->required()
                            ->maxLength(255)
                            ->columnSpanFull(),
                        TextInput::make('procedure_code')
                            ->label(PracticeLang::t('practice.ui.sifra_procedure'))
                            ->maxLength(255),
                        DateTimePicker::make('performed_at')
                            ->label(PracticeLang::t('practice.ui.izvedeno_opciono'))
                            ->native(false)
                            ->seconds(false),
                    ]),
                Section::make(PracticeLang::t('practice.ui.referenca'))
                    ->description(PracticeLang::t('practice.ui.procedura_moze_biti_vezana_za_konkretan_zub_opse'))
                    ->schema([
                        Radio::make('reference_mode')
                            ->label(PracticeLang::t('practice.ui.vrsta_reference'))
                            ->options([
                                'tooth' => PracticeLang::t('practice.ui.zub_opseg_zuba'),
                                'plan' => PracticeLang::t('practice.ui.plan_terapije'),
                                'none' => PracticeLang::t('practice.ui.nijedno'),
                            ])
                            ->default('none')
                            ->live()
                            ->required(),
                        Select::make('treatment_plan_id')
                            ->label(PracticeLang::t('practice.ui.plan_terapije'))
                            ->options(fn (): array => self::treatmentPlanOptions())
                            ->searchable()
                            ->required(fn (Get $get): bool => $get('reference_mode') === 'plan')
                            ->visible(fn (Get $get): bool => in_array($get('reference_mode'), ['plan', 'tooth'], true))
                            ->helperText(fn (Get $get): ?string => $get('reference_mode') === 'tooth' ? 'Opciono i za proceduru vezanu za zub.' : null),
                        Select::make('scope_type')
                            ->label(PracticeLang::t('practice.ui.opseg'))
                            ->options(self::scopeTypeOptions())
                            ->live()
                            ->required(fn (Get $get): bool => $get('reference_mode') === 'tooth')
                            ->visible(fn (Get $get): bool => $get('reference_mode') === 'tooth'),
                        TextInput::make('tooth_code')
                            ->label(PracticeLang::t('practice.ui.fdi_kod_zuba'))
                            ->helperText(PracticeLang::t('practice.ui.npr_11_stalni_ili_55_mlijecni'))
                            ->maxLength(2)
                            ->required(fn (Get $get): bool => $get('reference_mode') === 'tooth' && in_array($get('scope_type'), [ToothScopeType::Tooth->value, ToothScopeType::Surface->value], true))
                            ->visible(fn (Get $get): bool => $get('reference_mode') === 'tooth' && in_array($get('scope_type'), [ToothScopeType::Tooth->value, ToothScopeType::Surface->value], true)),
                        CheckboxList::make('surfaces')
                            ->label(PracticeLang::t('practice.ui.povrsine'))
                            ->options(self::surfaceOptions())
                            ->required(fn (Get $get): bool => $get('reference_mode') === 'tooth' && $get('scope_type') === ToothScopeType::Surface->value)
                            ->visible(fn (Get $get): bool => $get('reference_mode') === 'tooth' && $get('scope_type') === ToothScopeType::Surface->value),
                        Select::make('dentition')
                            ->label(PracticeLang::t('practice.ui.denticija'))
                            ->options(self::dentitionOptions())
                            ->live()
                            ->required(fn (Get $get): bool => $get('reference_mode') === 'tooth' && in_array($get('scope_type'), [ToothScopeType::Region->value, ToothScopeType::Jaw->value], true))
                            ->visible(fn (Get $get): bool => $get('reference_mode') === 'tooth' && in_array($get('scope_type'), [ToothScopeType::Region->value, ToothScopeType::Jaw->value], true)),
                        Select::make('quadrant')
                            ->label(PracticeLang::t('practice.ui.kvadrant'))
                            ->options(fn (Get $get): array => self::quadrantOptions(is_string($get('dentition')) ? $get('dentition') : null))
                            ->required(fn (Get $get): bool => $get('reference_mode') === 'tooth' && $get('scope_type') === ToothScopeType::Region->value)
                            ->visible(fn (Get $get): bool => $get('reference_mode') === 'tooth' && $get('scope_type') === ToothScopeType::Region->value),
                        Select::make('jaw')
                            ->label(PracticeLang::t('practice.ui.vilica'))
                            ->options(self::jawOptions())
                            ->required(fn (Get $get): bool => $get('reference_mode') === 'tooth' && $get('scope_type') === ToothScopeType::Jaw->value)
                            ->visible(fn (Get $get): bool => $get('reference_mode') === 'tooth' && $get('scope_type') === ToothScopeType::Jaw->value),
                    ]),
            ]);
    }

    public static function configureEdit(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(PracticeLang::t('practice.ui.sadrzaj_procedure'))
                    ->description(PracticeLang::t('practice.ui.pacijent_autor_referenca_zub_plan_i_status_se_ov'))
                    ->schema([
                        TextInput::make('procedure_text')
                            ->label(PracticeLang::t('practice.ui.opis_procedure'))
                            ->required()
                            ->maxLength(255),
                        TextInput::make('procedure_code')
                            ->label(PracticeLang::t('practice.ui.sifra_procedure'))
                            ->maxLength(255),
                        DateTimePicker::make('performed_at')
                            ->label(PracticeLang::t('practice.ui.izvedeno_opciono'))
                            ->native(false)
                            ->seconds(false),
                    ]),
            ]);
    }

    /** @return array<string, string> */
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

    /** @return array<string, string> */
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

    /** @return array<string, string> */
    public static function treatmentPlanOptions(): array
    {
        return TreatmentPlan::query()
            ->orderByDesc('created_at')
            ->get()
            ->mapWithKeys(fn (TreatmentPlan $plan): array => [$plan->id => $plan->title])
            ->all();
    }
}
