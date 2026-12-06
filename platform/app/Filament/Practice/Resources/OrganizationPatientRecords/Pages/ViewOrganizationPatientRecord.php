<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\OrganizationPatientRecords\Pages;

use App\Domain\Consent\SharedHistoryReader;
use App\Filament\Practice\Resources\OrganizationPatientRecords\OrganizationPatientRecordResource;
use App\Filament\Practice\Resources\OrganizationPatientRecords\Widgets\PatientOverviewWidget;
use App\Filament\Practice\Support\PracticeLang;
use App\Models\Organization;
use App\Models\OrganizationPatientRecord;
use App\Models\PatientIdentity;
use App\Models\ToothEvent;
use App\Models\User;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\Facades\Auth;

/**
 * T201. Prikaz kartona — Schemas\OrganizationPatientRecordInfolist (upozorenja na vrhu,
 * dekriptovan identitet, "Odontogram" placeholder "Uskoro").
 */
class ViewOrganizationPatientRecord extends ViewRecord
{
    protected static string $resource = OrganizationPatientRecordResource::class;

    /**
     * Spec 002 PX-23: pregled pacijenta (sljedeci termin, zadnja posjeta, dug, plan, istorija).
     */
    protected function getHeaderWidgets(): array
    {
        return [PatientOverviewWidget::class];
    }

    public function getHeaderWidgetsColumns(): int|array
    {
        return 1;
    }

    private function patientRecord(): OrganizationPatientRecord
    {
        $record = $this->getRecord();
        abort_unless($record instanceof OrganizationPatientRecord, 404);

        return $record;
    }

    protected function getHeaderActions(): array
    {
        return [
            // Istorija iz DRUGIH ordinacija, samo uz aktivnu saglasnost pacijenta (consent_grant).
            // Dugme se vidi kad grant postoji (jeftina provjera bez klinickih podataka); citanje i
            // audit se desavaju tek kad osoblje otvori prozor (SharedHistoryReader).
            Action::make('sharedHistory')
                ->label(PracticeLang::t('practice.shared_history.open'))
                ->icon('heroicon-o-arrows-right-left')
                ->color('info')
                ->visible(fn (): bool => app(SharedHistoryReader::class)->hasActiveGrant(
                    $this->patientRecord()->organization_id,
                    $this->patientRecord()->patient_identity_id,
                ))
                ->modalHeading(PracticeLang::t('practice.shared_history.title'))
                ->modalDescription(PracticeLang::t('practice.shared_history.description'))
                ->modalSubmitAction(false)
                ->modalCancelActionLabel(PracticeLang::t('practice.shared_history.close'))
                ->modalWidth('3xl')
                ->modalContent(function () {
                    $record = $this->patientRecord();
                    $user = Auth::user();
                    $organization = Organization::query()->find($record->organization_id);
                    $patient = PatientIdentity::query()->find($record->patient_identity_id);
                    $sources = $user instanceof User && $organization instanceof Organization && $patient instanceof PatientIdentity
                        ? app(SharedHistoryReader::class)->read($user, $organization, $patient)
                        : [];

                    return view('filament.practice.patient-records.shared-history', ['sources' => $sources]);
                }),
            Action::make('anamnesisReviewed')
                ->label(PracticeLang::t('practice.anamnesis.mark'))
                ->icon('heroicon-o-clipboard-document-check')
                ->color(fn (): string => $this->patientRecord()->anamnesisStale() ? 'warning' : 'gray')
                ->authorize(fn (): bool => Auth::user() instanceof User && Auth::user()->can('create', ToothEvent::class))
                ->requiresConfirmation()
                ->modalDescription(PracticeLang::t('practice.anamnesis.confirm'))
                ->action(function (): void {
                    $record = $this->patientRecord();
                    $record->forceFill(['anamnesis_reviewed_at' => now()])->save();
                    app(AuditLogger::class)->record(new AuditEvent(
                        action: 'patient.anamnesis_reviewed',
                        resourceType: 'organization_patient_records',
                        resourceId: (string) $record->id,
                        patientIdentityId: $record->patient_identity_id,
                        purpose: 'treatment',
                        consentGrantId: null,
                        result: 'success',
                        context: [],
                        actorUserId: Auth::id() !== null ? (string) Auth::id() : null,
                        actingOrganizationId: $record->organization_id,
                    ));
                    Notification::make()->title(PracticeLang::t('practice.anamnesis.marked'))->success()->send();
                }),
            EditAction::make(),
        ];
    }
}
