<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\ClinicalNotes\Schemas;

use App\Domain\Clinical\Shared\EncryptedBinary;
use App\Filament\Practice\Support\PracticeLang;
use App\Models\Encounter;
use App\Models\OrganizationPatientRecord;
use App\Models\Provider;
use Carbon\CarbonImmutable;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * tasks.md T204. `organization_id`/`status`/`supersedes_id`/`signed_at` NISU polja na formi —
 * `organization_id` dolazi iz TenantContext, `status` je uvijek 'draft' na kreiranju
 * (App\Domain\Clinical\Record\ClinicalNoteService::draft()), a `supersedes_id`/potpisivanje idu
 * ISKLJUČIVO kroz Tables\ClinicalNotesTable "Potpiši"/"Ispravi" akcije (Ustav §4) — nikad kroz
 * regularnu formu.
 *
 * `content` je VIRTUELNO polje (nije kolona na modelu — stvarna kolona `content_enc` je sifrovan
 * bytea, App\Domain\Clinical\Shared\EncryptedBinary). Pages\Create/EditClinicalNote i
 * Pages\ViewClinicalNote dekriptuju/sifruju ovo polje pri fill/save — sirov ciphertext se NIKAD ne
 * salje na formu (isto pravilo kao Pages\EditClinicalNote::mutateFormDataBeforeFill).
 *
 * `patient_identity_id`/`author_provider_id` koriste isti obrazac kao
 * Encounters\Schemas\EncounterForm (dekriptovana labela pacijenta preko
 * App\Models\OrganizationPatientRecord, provider ogranicen na aktivan angazman u organizaciji).
 *
 * `note_type` je slobodan text u bazi (nema CHECK ogranicenje, db/schema.sql sekcija 05) — Select
 * ovdje samo kurira najcesce vrijednosti radi konzistentnosti unosa (npr. AnamnesisService
 * eksplicitno koristi 'anamnesis' za isti model, vidi taj servis).
 */
class ClinicalNoteForm
{
    /** @return array<string, string> */
    public static function noteTypeOptions(): array
    {
        return [
            'progress' => 'Tok liječenja',
            'anamnesis' => 'Anamneza',
            'referral' => 'Uputnica',
            'discharge' => 'Otpusno pismo',
            'other' => 'Ostalo',
        ];
    }

    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(PracticeLang::t('practice.ui.klinicka_biljeska'))
                    ->columns(2)
                    ->schema([
                        Select::make('patient_identity_id')
                            ->label(PracticeLang::t('practice.ui.pacijent'))
                            ->options(fn (): array => self::patientOptions())
                            ->searchable()
                            ->required()
                            ->columnSpanFull(),
                        Select::make('encounter_id')
                            ->label(PracticeLang::t('practice.ui.susret'))
                            ->options(fn (): array => self::encounterOptions())
                            ->searchable()
                            ->helperText(PracticeLang::t('practice.ui.opciono_biljeska_moze_postojati_i_van_konkretnog')),
                        Select::make('author_provider_id')
                            ->label(PracticeLang::t('practice.ui.autor_stomatolog'))
                            ->options(fn (): array => self::providerOptions())
                            ->searchable()
                            ->required(),
                        Select::make('note_type')
                            ->label(PracticeLang::t('practice.ui.vrsta_biljeske'))
                            ->options(self::noteTypeOptions())
                            ->required(),
                        Textarea::make('content')
                            ->label(PracticeLang::t('practice.ui.sadrzaj'))
                            ->required()
                            ->rows(8)
                            ->columnSpanFull(),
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
    private static function encounterOptions(): array
    {
        return Encounter::query()
            ->orderByDesc('started_at')
            ->limit(200)
            ->get()
            ->mapWithKeys(fn (Encounter $encounter): array => [
                $encounter->id => sprintf('Susret %s (%s)', $encounter->started_at->format('d.m.Y H:i'), Str::limit($encounter->id, 8, '')),
            ])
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
