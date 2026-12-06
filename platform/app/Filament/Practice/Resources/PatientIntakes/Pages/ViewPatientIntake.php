<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\PatientIntakes\Pages;

use App\Domain\Clinical\Patient\PatientIntakeService;
use App\Filament\Practice\Resources\OrganizationPatientRecords\OrganizationPatientRecordResource;
use App\Filament\Practice\Resources\PatientIntakes\PatientIntakeResource;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeOptions;
use App\Models\OrganizationPatientRecord;
use App\Models\PatientIntake;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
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

    public function mount(int|string $record): void
    {
        parent::mount($record);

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

    protected function getHeaderActions(): array
    {
        return [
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
