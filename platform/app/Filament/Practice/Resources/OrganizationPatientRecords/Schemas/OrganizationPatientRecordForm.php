<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\OrganizationPatientRecords\Schemas;

use App\Domain\Crm\ClientTagService;
use App\Filament\Practice\Support\PracticeLang;
use App\Models\ClientTag;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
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
                Section::make(PracticeLang::t('growth.crm.section'))
                    ->columns(2)
                    ->schema([
                        // Virtuelno polje: dodjelu oznaka radi ClientTagService (Pages\EditOrganizationPatientRecord).
                        Select::make('tag_ids')
                            ->label(PracticeLang::t('growth.crm.tags'))
                            ->multiple()
                            ->options(fn (): array => ClientTag::query()->orderBy('name')->pluck('name', 'id')->all())
                            ->createOptionForm([
                                TextInput::make('name')->label(PracticeLang::t('growth.crm.tag_name'))->required()->maxLength(40),
                                Select::make('color')->label(PracticeLang::t('growth.crm.tag_color'))->options(array_combine(ClientTag::COLORS, ClientTag::COLORS))->default('gray')->required(),
                            ])
                            ->createOptionUsing(fn (array $data): string => app(ClientTagService::class)->create(is_string($data['name'] ?? null) ? $data['name'] : '', is_string($data['color'] ?? null) ? $data['color'] : 'gray')->id)
                            ->columnSpanFull(),
                        Toggle::make('marketing_opt_in')->label(PracticeLang::t('growth.crm.marketing_opt_in')),
                        Toggle::make('online_booking_blocked')->label(PracticeLang::t('growth.crm.online_booking_blocked'))->live(),
                        TextInput::make('booking_block_reason')
                            ->label(PracticeLang::t('growth.crm.booking_block_reason'))
                            ->maxLength(200)
                            ->visible(fn (Get $get): bool => (bool) $get('online_booking_blocked'))
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}
