<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\OrganizationPatientRecords\Schemas;

use App\Filament\Practice\Support\PracticeLang;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * T201 — Practice panel forma za lokalni karton (App\Models\OrganizationPatientRecord).
 *
 * Create i Edit imaju NAMJERNO razlicite seme (vidi
 * Pages\CreateOrganizationPatientRecord/Pages\EditOrganizationPatientRecord koji override-uju
 * `form()`, isti obrazac kao Availability formulari sa virtuelnim poljima):
 *
 *  - configureCreate(): `legal_name`/`date_of_birth`/`national_id`/`contact` su VIRTUELNA polja —
 *    NISU kolone na OrganizationPatientRecord. Pages\CreateOrganizationPatientRecord ih sastavlja
 *    u poziv App\Domain\Clinical\Patient\PatientRegistrar::register() (handleRecordCreation()),
 *    koji kreira i globalni PatientIdentity i ovaj lokalni karton u istoj operaciji — nikad
 *    direktan OrganizationPatientRecord::create().
 *  - configureEdit(): SAMO `local_record_number` i `status`. `alerts_summary` je racunat klinicki
 *    rezime (App\Domain\Clinical\Patient\PatientAlertsSummary::refresh()), ne slobodno-tekstualno
 *    polje — namjerno izostavljeno sa forme. Sifrovani identitet
 *    (legal_name_enc/date_of_birth_enc/contact_enc) pripada globalnom PatientIdentity, van dosega
 *    ovog taska (T201 fajlovi su App\Domain\Clinical\Patient/App\Filament\Practice\Resources
 *    \OrganizationPatientRecords, ne PatientIdentity resurs).
 */
final class OrganizationPatientRecordForm
{
    /** @return array<string, string> */
    public static function statusOptions(): array
    {
        return [
            'active' => 'Aktivan',
            'inactive' => 'Neaktivan',
        ];
    }

    public static function configureCreate(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(PracticeLang::t('practice.ui.novi_pacijent'))
                    ->description(PracticeLang::t('practice.ui.kreira_se_globalni_identitet_pacijenta_i_lokalni'))
                    ->columns(2)
                    ->schema([
                        TextInput::make('legal_name')
                            ->label(PracticeLang::t('practice.ui.ime_i_prezime'))
                            ->maxLength(255),
                        DatePicker::make('date_of_birth')
                            ->label(PracticeLang::t('practice.ui.datum_rodjenja'))
                            ->native(false),
                        TextInput::make('national_id')
                            ->label(PracticeLang::t('practice.ui.jmbg_licni_broj'))
                            ->maxLength(255),
                        TextInput::make('contact')
                            ->label(PracticeLang::t('practice.ui.kontakt_telefon_email'))
                            ->maxLength(255),
                        TextInput::make('local_record_number')
                            ->label(PracticeLang::t('practice.ui.lokalni_broj_kartona'))
                            ->maxLength(255)
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    public static function configureEdit(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(PracticeLang::t('practice.ui.karton'))
                    ->columns(2)
                    ->schema([
                        TextInput::make('local_record_number')
                            ->label(PracticeLang::t('practice.ui.lokalni_broj_kartona'))
                            ->maxLength(255),
                        Select::make('status')
                            ->label(PracticeLang::t('practice.ui.status'))
                            ->options(self::statusOptions())
                            ->required(),
                    ]),
            ]);
    }
}
