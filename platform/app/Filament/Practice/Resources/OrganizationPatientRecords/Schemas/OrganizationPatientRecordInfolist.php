<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\OrganizationPatientRecords\Schemas;

use App\Domain\Clinical\Shared\EncryptedBinary;
use App\Filament\Practice\Support\PracticeLang;
use App\Models\ClientTagAssignment;
use App\Models\Document;
use App\Models\OrganizationPatientRecord;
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
 * Fotografije klijenta (prije/poslije) vidi uloga sa pravom na dokumente.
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
                Section::make(PracticeLang::t('growth.crm.section'))
                    ->columns(4)
                    ->schema([
                        TextEntry::make('visit_count')->label(PracticeLang::t('growth.crm.visits')),
                        TextEntry::make('last_visit_at')->label(PracticeLang::t('growth.crm.last_visit'))->dateTime('d.m.Y.')->placeholder(PracticeLang::t('growth.crm.never')),
                        TextEntry::make('no_show_count')->label(PracticeLang::t('growth.crm.no_shows'))
                            ->color(fn (OrganizationPatientRecord $record): string => $record->no_show_count > 0 ? 'danger' : 'gray'),
                        TextEntry::make('loyalty_points')->label(PracticeLang::t('growth.crm.loyalty_points')),
                        TextEntry::make('tags')->label(PracticeLang::t('growth.crm.tags'))->badge()
                            ->getStateUsing(fn (OrganizationPatientRecord $record): array => ClientTagAssignment::query()->where('patient_identity_id', $record->patient_identity_id)->with('tag')->get()->map(fn (ClientTagAssignment $a): string => $a->tag->name ?? '')->filter()->values()->all())
                            ->placeholder('—'),
                        TextEntry::make('crm_warning')->hiddenLabel()->columnSpanFull()->color('danger')->weight('bold')
                            ->getStateUsing(fn (OrganizationPatientRecord $record): ?string => self::crmWarning($record))
                            ->visible(fn (OrganizationPatientRecord $record): bool => self::crmWarning($record) !== null),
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
                Section::make(PracticeLang::t('practice.photos.title'))
                    ->description(PracticeLang::t('practice.photos.description'))
                    ->visible(fn (OrganizationPatientRecord $record): bool => Auth::user() instanceof User && Auth::user()->can('viewAny', Document::class)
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

    private static function crmWarning(OrganizationPatientRecord $record): ?string
    {
        $parts = [];

        if ($record->no_show_count > 0) {
            $parts[] = PracticeLang::t('growth.crm.warning_no_shows', ['count' => $record->no_show_count]);
        }

        if ($record->online_booking_blocked) {
            $parts[] = PracticeLang::t('growth.crm.warning_blocked');
        }

        return $parts === [] ? null : implode(' ', $parts);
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
