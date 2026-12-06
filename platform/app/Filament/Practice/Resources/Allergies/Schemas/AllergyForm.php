<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\Allergies\Schemas;

use App\Filament\Practice\Support\PracticeLang;
use App\Models\OrganizationPatientRecord;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

/**
 * tasks.md T203. `organization_id`/`recorded_by` NISU polja na formi — pune se iz TenantContext/
 * CurrentUserContext (vidi Pages\CreateAllergy), isti obrazac kao LocationClosureForm.
 *
 * `organization_patient_record_id` je virtuelno polje (Allergy nema tu kolonu, samo
 * `patient_identity_id`) — Pages\Create/EditAllergy prevode karton <-> globalni identitet
 * pacijenta, isti obrazac virtuelnog polja kao `effective_from`/`effective_to` u
 * LocationOpeningHourForm. Opcije su OrganizationPatientRecord::query() koji je već tenant-scoped
 * preko BelongsToTenant (isti obrazac kao Select::make('location_id') u LocationOpeningHourForm).
 *
 * `verification_status` je namjerno prost TextInput, ne Select — Allergy modelov komentar
 * eksplicitno upozorava da kolona nema DB CHECK i da se ne pretpostavljaju vrijednosti enuma.
 *
 * `criticality` REST FHIR AllergyIntolerance.criticality ('low'|'high'|'unable-to-assess', vidi
 * App\Domain\Clinical\Patient\PatientAlertsSummary) — obavezan Select jer `criticality = 'high'`
 * direktno hrani organization_patient_records.alerts_summary (spec.md US-03 acceptance).
 */
class AllergyForm
{
    /** @return array<string, string> */
    public static function criticalityOptions(): array
    {
        return [
            'low' => 'Niska',
            'high' => 'Visoka (kritična)',
            'unable-to-assess' => 'Nije moguće procijeniti',
        ];
    }

    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(PracticeLang::t('practice.ui.alergija'))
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
                        TextInput::make('substance_text')
                            ->label(PracticeLang::t('practice.ui.alergen'))
                            ->required()
                            ->maxLength(255),
                        TextInput::make('substance_code')
                            ->label(PracticeLang::t('practice.ui.sifra_alergena'))
                            ->helperText(PracticeLang::t('practice.ui.opciono_npr_kod_iz_kataloga_supstanci'))
                            ->maxLength(255),
                        Select::make('criticality')
                            ->label(PracticeLang::t('practice.ui.kriticnost'))
                            ->options(self::criticalityOptions())
                            ->required(),
                        TextInput::make('verification_status')
                            ->label(PracticeLang::t('practice.ui.status_potvrde'))
                            ->default('unconfirmed')
                            ->required()
                            ->maxLength(255),
                        Textarea::make('reaction')
                            ->label(PracticeLang::t('practice.ui.reakcija'))
                            ->rows(2)
                            ->columnSpanFull(),
                        DateTimePicker::make('recorded_at')
                            ->label(PracticeLang::t('practice.ui.evidentirano'))
                            ->native(false)
                            ->seconds(false)
                            ->default(now())
                            ->required(),
                    ]),
            ]);
    }
}
