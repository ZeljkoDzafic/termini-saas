<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\Conditions\Schemas;

use App\Domain\Clinical\Coding\Mkb10Dental;
use App\Enums\ConditionClinicalStatus;
use App\Filament\Practice\Support\PracticeLang;
use App\Models\OrganizationPatientRecord;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

/**
 * tasks.md T203. `organization_id`/`author_provider_id`/`record_status`/`supersedes_id` NISU
 * polja na formi — isti obrazac kao Medications\Schemas\MedicationForm.
 *
 * `organization_patient_record_id` je virtuelno polje (Condition nema tu kolonu, samo
 * `patient_identity_id`) — isti obrazac kao Allergies\Schemas\AllergyForm.
 *
 * `encounter_id` je namjerno izostavljen — isto obrazloženje kao MedicationForm.
 */
class ConditionForm
{
    /** @return array<string, string> */
    public static function statusOptions(): array
    {
        return [
            ConditionClinicalStatus::Active->value => 'Aktivna',
            ConditionClinicalStatus::Resolved->value => 'Razriješena',
            ConditionClinicalStatus::Remission->value => 'Remisija',
        ];
    }

    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(PracticeLang::t('practice.ui.dijagnoza'))
                    ->columns(2)
                    ->schema([
                        Select::make('organization_patient_record_id')
                            ->label(PracticeLang::t('practice.ui.karton_pacijenta'))
                            ->options(fn (): array => OrganizationPatientRecord::query()
                                ->get()
                                ->mapWithKeys(fn (OrganizationPatientRecord $record): array => [
                                    $record->id => $record->local_record_number ?? ('Karton '.Str::limit($record->id, 8, '')),
                                ])
                                ->all())
                            ->searchable()
                            ->required()
                            ->columnSpanFull(),
                        TextInput::make('condition_text')
                            ->label(PracticeLang::t('practice.ui.dijagnoza'))
                            ->required()
                            ->maxLength(255),
                        Select::make('condition_code')
                            ->label(PracticeLang::t('practice.ui.sifra_dijagnoze'))
                            ->helperText(PracticeLang::t('practice.ui.opciono_npr_icd_10_kod'))
                            // MKB-10 za stomatologiju; postojeca sifra van sifarnika ostaje izabrana.
                            ->options(fn (?string $state): array => Mkb10Dental::options() + ($state !== null && $state !== '' && ! isset(Mkb10Dental::CODES[$state]) ? [$state => $state] : []))
                            ->searchable()
                            ->live()
                            ->afterStateUpdated(function (?string $state, Get $get, Set $set): void {
                                $text = $get('condition_text');

                                if ($state !== null && isset(Mkb10Dental::CODES[$state]) && (! is_string($text) || trim($text) === '')) {
                                    $set('condition_text', Mkb10Dental::label($state));
                                }
                            }),
                        Select::make('clinical_status')
                            ->label(PracticeLang::t('practice.ui.klinicki_status'))
                            ->options(self::statusOptions())
                            ->default(ConditionClinicalStatus::Active->value)
                            ->required(),
                        DatePicker::make('onset_date')
                            ->label(PracticeLang::t('practice.ui.datum_pocetka')),
                        DateTimePicker::make('effective_at')
                            ->label(PracticeLang::t('practice.ui.na_snazi_od'))
                            ->native(false)
                            ->seconds(false)
                            ->default(now())
                            ->required(),
                    ]),
            ]);
    }
}
