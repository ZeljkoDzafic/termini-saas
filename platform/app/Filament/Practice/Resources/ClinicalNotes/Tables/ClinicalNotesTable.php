<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\ClinicalNotes\Tables;

use App\Domain\Clinical\Record\ClinicalNoteService;
use App\Domain\Clinical\Record\Exceptions\InvalidCorrectionStateException;
use App\Domain\Clinical\Record\Exceptions\SignedRecordImmutableException;
use App\Domain\Clinical\Shared\EncryptedBinary;
use App\Enums\ClinicalRecordStatus;
use App\Filament\Practice\Resources\ClinicalNotes\Schemas\ClinicalNoteForm;
use App\Filament\Practice\Support\PracticeLang;
use App\Models\ClinicalNote;
use App\Models\Organization;
use App\Models\PatientIdentity;
use App\Models\Provider;
use App\Models\User;
use App\Support\Authorization\AccessEvaluator;
use App\Support\Authorization\Permission;
use App\Support\Authorization\Purpose;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

/**
 * tasks.md T204, Ustav §4. "Potpiši" i "Ispravi" IDU ISKLJUČIVO kroz ClinicalNoteService — nikad
 * `$record->update([...])` direktno:
 *   - "Potpiši" (vidljivo/omoguceno SAMO na 'draft' biljeskama) zove ClinicalNoteService::sign(),
 *     hvata SignedRecordImmutableException (npr. dvostruk klik/race — vec potpisano izmedju
 *     ucitavanja tabele i klika) i prikazuje ga kao notifikaciju, nikad nehvatan 500.
 *   - "Ispravi" (vidljivo SAMO na 'signed' biljeskama — JEDINI nacin da se sadrzaj potpisane
 *     biljeske promijeni, Ustav §4) otvara mali formular (novi sadrzaj + autor korekcije) i zove
 *     ClinicalNoteService::correct(), sto pravi NOVI red sa supersedes_id dok original ostaje
 *     bajt-identican osim status kolone (dokazano u
 *     tests/Feature/Clinical/EncounterAndSignedRecordVersioningTest); hvata
 *     InvalidCorrectionStateException (npr. pokusaj korekcije nad vec corrected/entered_in_error
 *     zapisom) kao notifikaciju.
 * Nema bulk/delete akcija — ClinicalNotePolicy::delete() uvijek vraca false (nema brisanja
 * kliničkog zapisa). "Uredi" (EditAction) automatski postuje ClinicalNotePolicy::update() —
 * sakriveno/onemoguceno cim je status Signed/Corrected, bez ikakve dodatne provjere ovdje.
 */
class ClinicalNotesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('patient_identity_id')
                    ->label(PracticeLang::t('practice.ui.pacijent'))
                    ->getStateUsing(function (ClinicalNote $record): string {
                        $identity = $record->patientIdentity;
                        $name = $identity !== null ? EncryptedBinary::decrypt($identity->legal_name_enc) : null;

                        return $name ?? '—';
                    }),
                TextColumn::make('authorProvider.display_name')
                    ->label(PracticeLang::t('practice.ui.autor'))
                    ->default('—')
                    ->searchable(),
                TextColumn::make('note_type')
                    ->label(PracticeLang::t('practice.ui.vrsta'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => ClinicalNoteForm::noteTypeOptions()[$state] ?? $state),
                TextColumn::make('status')
                    ->label(PracticeLang::t('practice.ui.status'))
                    ->badge()
                    ->formatStateUsing(fn (ClinicalRecordStatus $state): string => match ($state) {
                        ClinicalRecordStatus::Draft => 'Draft',
                        ClinicalRecordStatus::Signed => 'Potpisana',
                        ClinicalRecordStatus::Corrected => 'Ispravljena',
                        ClinicalRecordStatus::EnteredInError => 'Pogrešno unesena',
                    })
                    ->color(fn (ClinicalRecordStatus $state): string => match ($state) {
                        ClinicalRecordStatus::Draft => 'gray',
                        ClinicalRecordStatus::Signed => 'success',
                        ClinicalRecordStatus::Corrected => 'warning',
                        ClinicalRecordStatus::EnteredInError => 'danger',
                    }),
                TextColumn::make('created_at')
                    ->label(PracticeLang::t('practice.ui.kreirana'))
                    ->dateTime('d.m.Y H:i')
                    ->sortable(),
                TextColumn::make('signed_at')
                    ->label(PracticeLang::t('practice.ui.potpisana'))
                    ->dateTime('d.m.Y H:i')
                    ->placeholder('—')
                    ->sortable(),
            ])
            ->filters([
                //
            ])
            ->recordActions([
                ViewAction::make(),
                Action::make('sign')
                    ->label(PracticeLang::t('practice.ui.potpisi'))
                    ->icon('heroicon-o-pencil-square')
                    ->color('success')
                    ->requiresConfirmation()
                    ->visible(fn (ClinicalNote $record): bool => $record->status === ClinicalRecordStatus::Draft)
                    ->authorize('update')
                    ->action(function (ClinicalNote $record): void {
                        try {
                            app(ClinicalNoteService::class)->sign($record);
                        } catch (SignedRecordImmutableException) {
                            Notification::make()
                                ->title(PracticeLang::t('practice.ui.potpisivanje_odbijeno_biljeska_vise_nije_draft'))
                                ->body(PracticeLang::t('practice.ui.neko_je_u_medjuvremenu_vec_potpisao_ili_izmijeni'))
                                ->danger()
                                ->send();

                            return;
                        }

                        Notification::make()
                            ->title(PracticeLang::t('practice.ui.biljeska_potpisana'))
                            ->success()
                            ->send();
                    }),
                Action::make('correct')
                    ->label(PracticeLang::t('practice.ui.ispravi'))
                    ->icon('heroicon-o-document-duplicate')
                    ->color('warning')
                    ->visible(fn (ClinicalNote $record): bool => $record->status === ClinicalRecordStatus::Signed)
                    // NAMJERNO ne '->authorize('update')': ClinicalNotePolicy::update() UVIJEK
                    // vraca false kad je status Signed (Ustav §4 veto), sto bi ovu akciju ucinilo
                    // trajno nedostupnom bas kad treba da bude dostupna. Isto tako NIJE
                    // '->authorize('create')' — ClinicalNotePolicy::create(User $user) ne prima
                    // pacijenta, pa EvaluatesAccess::decide() prolazi kroz evaluateCareRelationship
                    // sa $patient=null, koji TRIVIJALNO vraca true za bilo koju patient-scoped
                    // dozvolu (AccessEvaluator::evaluateCareRelationship) — to bi dozvolilo
                    // korekciju biljeske PACIJENTA SA KOJIM ordinacija nema odnos/consent, sto je
                    // rupa u Ustav §2/§3 provjeri. Ovdje se zato direktno poziva ISTA
                    // AccessEvaluator formula koju EvaluatesAccess trait koristi u policy-jima
                    // (Permission::ClinicalSign, Purpose::Treatment), ali sa PACIJENTOM OVOG
                    // KONKRETNOG reda — ekvivalentno ClinicalNotePolicy::update() bez status veta.
                    ->authorize(function (ClinicalNote $record): bool {
                        $user = Auth::user();

                        if (! $user instanceof User) {
                            return false;
                        }

                        $organizationId = app(TenantContext::class)->id();
                        $organization = $organizationId === null ? null : Organization::query()->find($organizationId);

                        if (! $organization instanceof Organization) {
                            return false;
                        }

                        $patient = $record->patientIdentity;

                        return app(AccessEvaluator::class)->evaluate(
                            $user,
                            $organization,
                            Permission::ClinicalSign,
                            Purpose::Treatment,
                            Permission::ClinicalSign->defaultScope(),
                            $patient instanceof PatientIdentity ? $patient : null,
                        )->allowed;
                    })
                    ->schema([
                        Select::make('author_provider_id')
                            ->label(PracticeLang::t('practice.ui.autor_korekcije'))
                            ->options(fn (): array => self::providerOptions())
                            ->searchable()
                            ->required(),
                        Textarea::make('new_content')
                            ->label(PracticeLang::t('practice.ui.ispravljen_sadrzaj'))
                            ->required()
                            ->rows(8),
                    ])
                    ->action(function (ClinicalNote $record, array $data): void {
                        $authorProviderId = $data['author_provider_id'] ?? null;
                        $newContent = $data['new_content'] ?? null;

                        try {
                            app(ClinicalNoteService::class)->correct(
                                $record,
                                is_string($newContent) ? $newContent : '',
                                is_string($authorProviderId) ? $authorProviderId : '',
                            );
                        } catch (InvalidCorrectionStateException $e) {
                            Notification::make()
                                ->title(PracticeLang::t('practice.ui.korekcija_odbijena'))
                                ->body($e->getMessage())
                                ->danger()
                                ->send();

                            return;
                        }

                        Notification::make()
                            ->title(PracticeLang::t('practice.ui.korekcija_sacuvana_kao_nova_verzija_biljeske'))
                            ->success()
                            ->send();
                    }),
                EditAction::make(),
            ])
            ->toolbarActions([
                //
            ]);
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
