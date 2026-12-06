<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\Medications\Schemas;

use App\Enums\MedicationStatus;
use App\Filament\Practice\Support\PracticeLang;
use App\Models\OrganizationPatientRecord;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

/**
 * tasks.md T203. `organization_id`/`author_provider_id`/`record_status`/`supersedes_id` NISU
 * polja na formi — pune se iz TenantContext/CurrentUserContext ili su fiksne posljedice servisnog
 * poziva (vidi Pages\CreateMedication/EditMedication), isti obrazac kao LocationClosureForm.
 *
 * `organization_patient_record_id` je virtuelno polje (Medication nema tu kolonu, samo
 * `patient_identity_id`) — isti obrazac kao Allergies\Schemas\AllergyForm.
 *
 * `encounter_id` je namjerno izostavljen — Encounter Filament resurs ne postoji u ovom tasku
 * (paralelan zadatak), lijek zabilježen ovdje je samostalan zapis (encounter_id ostaje NULL,
 * kolona je nullable u schema.sql sekciji 05).
 */
class MedicationForm
{
    /** @return array<string, string> */
    public static function statusOptions(): array
    {
        return [
            MedicationStatus::Active->value => 'Aktivan',
            MedicationStatus::Completed->value => 'Završen',
            MedicationStatus::Stopped->value => 'Obustavljen',
        ];
    }

    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(PracticeLang::t('practice.ui.lijek'))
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
                        TextInput::make('medication_text')
                            ->label(PracticeLang::t('practice.ui.lijek'))
                            ->required()
                            ->maxLength(255),
                        TextInput::make('medication_code')
                            ->label(PracticeLang::t('practice.ui.sifra_lijeka'))
                            ->helperText(PracticeLang::t('practice.ui.opciono_npr_kod_iz_kataloga_lijekova'))
                            ->maxLength(255),
                        TextInput::make('dosage_text')
                            ->label(PracticeLang::t('practice.ui.doziranje'))
                            ->maxLength(255)
                            ->columnSpanFull(),
                        Select::make('medication_status')
                            ->label(PracticeLang::t('practice.ui.status'))
                            ->options(self::statusOptions())
                            ->default(MedicationStatus::Active->value)
                            ->required(),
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
