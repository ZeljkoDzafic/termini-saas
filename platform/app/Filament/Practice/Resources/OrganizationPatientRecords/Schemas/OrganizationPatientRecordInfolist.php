<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\OrganizationPatientRecords\Schemas;

use App\Domain\Clinical\Odontogram\OdontogramProjector;
use App\Domain\Clinical\Odontogram\OdontogramVisual;
use App\Domain\Clinical\Shared\EncryptedBinary;
use App\Enums\Dentition;
use App\Filament\Practice\Resources\OrganizationPatientRecords\OrganizationPatientRecordResource;
use App\Filament\Practice\Support\PracticeLang;
use App\Models\Document;
use App\Models\OrganizationPatientRecord;
use App\Models\ToothEvent;
use App\Models\User;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

/**
 * T201 — Pages\ViewOrganizationPatientRecord. Redoslijed sekcija je namjerno "Upozorenja" prvo
 * (spec.md US-03 acceptance: "kritična alergija je vidljiva na vrhu kartona" —
 * organization_patient_records.alerts_summary, App\Domain\Clinical\Patient\PatientAlertsSummary).
 *
 * "Odontogram" sekcija prikazuje mali pregled stanja zuba i vodi na Pages\ViewOdontogram, gdje se
 * nalazi upisuju (odontogram v2).
 */
final class OrganizationPatientRecordInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(PracticeLang::t('practice.ui.upozorenja'))
                    ->schema([
                        TextEntry::make('alerts_summary')
                            ->hiddenLabel()
                            ->getStateUsing(fn (OrganizationPatientRecord $record): string => self::alertsText($record))
                            ->color(fn (OrganizationPatientRecord $record): string => self::alertsColor($record))
                            ->weight('bold')
                            ->size('lg'),
                        TextEntry::make('anamnesis_reviewed_at')
                            ->label(PracticeLang::t('practice.anamnesis.label'))
                            ->getStateUsing(fn (OrganizationPatientRecord $record): string => $record->anamnesis_reviewed_at === null
                                ? PracticeLang::t('practice.anamnesis.never')
                                : $record->anamnesis_reviewed_at->format('d.m.Y.').($record->anamnesisStale() ? ' · '.PracticeLang::t('practice.anamnesis.stale') : ''))
                            ->color(fn (OrganizationPatientRecord $record): string => $record->anamnesisStale() ? 'warning' : 'gray')
                            ->icon(fn (OrganizationPatientRecord $record): ?string => $record->anamnesisStale() ? 'heroicon-o-exclamation-triangle' : null),
                    ]),
                Section::make(PracticeLang::t('practice.ui.identitet_pacijenta'))
                    ->columns(2)
                    ->schema([
                        TextEntry::make('legal_name')
                            ->label(PracticeLang::t('practice.ui.ime_i_prezime'))
                            ->getStateUsing(fn (OrganizationPatientRecord $record): ?string => EncryptedBinary::decrypt($record->patientIdentity?->legal_name_enc)),
                        TextEntry::make('date_of_birth')
                            ->label(PracticeLang::t('practice.ui.datum_rodjenja'))
                            ->getStateUsing(fn (OrganizationPatientRecord $record): ?string => EncryptedBinary::decrypt($record->patientIdentity?->date_of_birth_enc)),
                        TextEntry::make('contact')
                            ->label(PracticeLang::t('practice.ui.kontakt'))
                            ->getStateUsing(fn (OrganizationPatientRecord $record): ?string => EncryptedBinary::decrypt($record->patientIdentity?->contact_enc)),
                        TextEntry::make('local_record_number')
                            ->label(PracticeLang::t('practice.ui.lokalni_broj_kartona'))
                            ->placeholder('—'),
                        TextEntry::make('status')
                            ->label(PracticeLang::t('practice.ui.status'))
                            ->badge()
                            ->formatStateUsing(fn (string $state): string => OrganizationPatientRecordForm::statusOptions()[$state] ?? $state),
                    ]),
                Section::make(PracticeLang::t('practice.odontogram.title'))
                    // Klinicki sadrzaj: samo uloge sa ClinicalRead (ToothEventPolicy::viewAny);
                    // recepcija vidi karton bez odontograma.
                    ->visible(fn (): bool => Auth::user() instanceof User && Auth::user()->can('viewAny', ToothEvent::class))
                    ->schema([
                        View::make('filament.practice.odontogram-preview')
                            ->viewData(fn (OrganizationPatientRecord $record): array => [
                                'teeth' => OdontogramVisual::build(
                                    app(OdontogramProjector::class)->project($record->patient_identity_id, $record->organization_id),
                                    Dentition::Permanent,
                                ),
                                'url' => OrganizationPatientRecordResource::getUrl('view-odontogram', ['record' => $record]),
                            ]),
                    ]),
                Section::make(PracticeLang::t('practice.photos.title'))
                    ->description(PracticeLang::t('practice.photos.description'))
                    ->visible(fn (OrganizationPatientRecord $record): bool => Auth::user() instanceof User && Auth::user()->can('viewAny', ToothEvent::class)
                        && Document::query()->where('organization_id', $record->organization_id)->where('patient_identity_id', $record->patient_identity_id)->exists())
                    ->collapsible()
                    ->schema([
                        View::make('filament.practice.patient-photos')
                            ->viewData(fn (OrganizationPatientRecord $record): array => [
                                'documents' => Document::query()
                                    ->where('organization_id', $record->organization_id)
                                    ->where('patient_identity_id', $record->patient_identity_id)
                                    ->orderByDesc('created_at')
                                    ->limit(24)
                                    ->get(),
                            ]),
                    ]),
            ]);
    }

    private static function alertsText(OrganizationPatientRecord $record): string
    {
        /** @var Collection<int, array{type?: string, text?: string, criticality?: string|null, critical?: bool, recorded_at?: string}> $items */
        $items = collect($record->alerts_summary);

        if ($items->isEmpty()) {
            return 'Nema evidentiranih upozorenja.';
        }

        return $items
            ->map(static fn (array $item): string => (($item['critical'] ?? false) ? '⚠ ' : '').(string) ($item['text'] ?? ''))
            ->implode(' • ');
    }

    private static function alertsColor(OrganizationPatientRecord $record): string
    {
        /** @var Collection<int, array{critical?: bool}> $items */
        $items = collect($record->alerts_summary);

        if ($items->isEmpty()) {
            return 'gray';
        }

        return $items->contains(static fn (array $item): bool => (bool) ($item['critical'] ?? false)) ? 'danger' : 'warning';
    }
}
