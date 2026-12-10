<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\PatientIntakes\Pages;

use App\Domain\Clinical\Patient\PatientIntakeService;
use App\Domain\Forms\IntakeConsentService;
use App\Filament\Practice\Resources\OrganizationPatientRecords\OrganizationPatientRecordResource;
use App\Filament\Practice\Resources\PatientIntakes\PatientIntakeResource;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeOptions;
use App\Models\IntakeConsent;
use App\Models\OrganizationPatientRecord;
use App\Models\PatientIntake;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\Facades\Lang;
use RuntimeException;

/**
 * Pregled samoprijave: desifrovani podaci (citanje se auditira) i odluka osoblja.
 */
class ViewPatientIntake extends ViewRecord
{
    protected static string $resource = PatientIntakeResource::class;

    protected string $view = 'filament.practice.pages.patient-intake';

    /** @var array<string, mixed>|null */
    public ?array $intakeData = null;

    /** @var list<array{id: string, scope: string, label: string, version: string, granted: string, revoked: ?string}> */
    public array $consentRows = [];

    public function mount(int|string $record): void
    {
        parent::mount($record);
        $this->loadConsents();

        $intake = $this->intake();
        $this->intakeData = $intake->status === 'rejected' ? PatientIntakeService::decrypt($intake) : app(PatientIntakeService::class)->read($intake);
    }

    /**
     * Sifrovane bytea kolone (stream) ne smiju u Livewire stanje; prikaz koristi $intakeData.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        return [];
    }

    public function getTitle(): string
    {
        return PatientIntakeService::name($this->intake());
    }

    private function loadConsents(): void
    {
        $this->consentRows = [];

        foreach (app(IntakeConsentService::class)->forIntake($this->intake()) as $consent) {
            $key = 'intake_forms.scope_'.$consent->scope;
            $this->consentRows[] = [
                'id' => $consent->id,
                'scope' => $consent->scope,
                'label' => Lang::has($key) ? PracticeLang::t($key) : $consent->scope,
                'version' => $consent->consent_version,
                'granted' => $consent->granted_at->format('d.m.Y.'),
                'revoked' => $consent->revoked_at?->format('d.m.Y.'),
            ];
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('revoke_consent')
                ->label(PracticeLang::t('intake_forms.revoke'))
                ->icon('heroicon-o-shield-exclamation')
                ->color('warning')
                ->visible(fn (): bool => array_filter($this->consentRows, static fn (array $r): bool => $r['revoked'] === null) !== [])
                ->authorize('update')
                ->modalDescription(PracticeLang::t('intake_forms.revoke_hint'))
                ->schema(fn (): array => [
                    Select::make('consent')
                        ->label(PracticeLang::t('intake_forms.revoke_select'))
                        ->options(array_column(array_filter($this->consentRows, static fn (array $r): bool => $r['revoked'] === null), 'label', 'id'))
                        ->required(),
                    TextInput::make('reason')->label(PracticeLang::t('intake_forms.revoke_reason'))->maxLength(300),
                ])
                ->action(function (array $data): void {
                    $consent = IntakeConsent::query()->whereKey(is_string($data['consent'] ?? null) ? $data['consent'] : '')->where('patient_intake_id', $this->intake()->id)->first();

                    if (! $consent instanceof IntakeConsent) {
                        return;
                    }

                    app(IntakeConsentService::class)->revoke($consent, is_string($data['reason'] ?? null) ? $data['reason'] : null);
                    $this->intakeData = app(PatientIntakeService::class)->read($this->intake()->refresh());
                    $this->loadConsents();
                    Notification::make()->title(PracticeLang::t('intake_forms.revoked_ok'))->success()->send();
                }),
            Action::make('accept')
                ->label(PracticeLang::t('practice.intake.accept'))
                ->icon('heroicon-o-check-circle')
                ->color('success')
                ->visible(fn (): bool => $this->intake()->status === 'pending')
                ->authorize('update')
                ->modalHeading(PracticeLang::t('practice.intake.accept'))
                ->schema(fn (): array => [
                    Radio::make('patient')
                        ->label(PracticeLang::t('practice.intake.match_label'))
                        ->options($this->matchOptions())
                        ->default('new')
                        ->required(),
                ])
                ->action(function (array $data): void {
                    $choice = is_string($data['patient'] ?? null) ? $data['patient'] : 'new';

                    try {
                        $identity = app(PatientIntakeService::class)->accept($this->intake(), $choice === 'new' ? null : $choice);
                    } catch (RuntimeException) {
                        Notification::make()->title(PracticeLang::t('practice.billing.notifications.failed'))->danger()->send();

                        return;
                    }

                    Notification::make()->title(PracticeLang::t('practice.intake.accepted'))->success()->send();
                    $record = OrganizationPatientRecord::query()->where('patient_identity_id', $identity->id)->first();
                    $this->redirect($record instanceof OrganizationPatientRecord
                        ? OrganizationPatientRecordResource::getUrl('view', ['record' => $record])
                        : PatientIntakeResource::getUrl('index'));
                }),
            Action::make('reject')
                ->label(PracticeLang::t('practice.intake.reject'))
                ->icon('heroicon-o-x-circle')
                ->color('danger')
                ->visible(fn (): bool => $this->intake()->status === 'pending')
                ->authorize('update')
                ->requiresConfirmation()
                ->modalDescription(PracticeLang::t('practice.intake.reject_hint'))
                ->action(function (): void {
                    app(PatientIntakeService::class)->reject($this->intake());
                    Notification::make()->title(PracticeLang::t('practice.intake.rejected'))->success()->send();
                    $this->redirect(PatientIntakeResource::getUrl('index'));
                }),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function matchOptions(): array
    {
        $options = ['new' => PracticeLang::t('practice.intake.match_new')];

        foreach (app(PatientIntakeService::class)->candidates($this->intake()) as $candidate) {
            $options[$candidate->id] = PracticeLang::t('practice.intake.match_existing', ['name' => PracticeOptions::patientLabel($candidate)]);
        }

        return $options;
    }

    private function intake(): PatientIntake
    {
        $record = $this->getRecord();

        if (! $record instanceof PatientIntake) {
            throw new RuntimeException('Ocekivan PatientIntake.');
        }

        return $record;
    }
}
