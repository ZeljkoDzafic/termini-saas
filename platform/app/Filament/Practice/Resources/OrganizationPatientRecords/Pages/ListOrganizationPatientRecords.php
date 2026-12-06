<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\OrganizationPatientRecords\Pages;

use App\Domain\Clinical\Patient\PilotPatientImporter;
use App\Filament\Practice\Resources\OrganizationPatientRecords\OrganizationPatientRecordResource;
use App\Filament\Practice\Support\PracticeLang;
use App\Models\OrganizationPatientRecord;
use App\Support\Tenancy\TenantContext;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Storage;
use Throwable;

class ListOrganizationPatientRecords extends ListRecords
{
    protected static string $resource = OrganizationPatientRecordResource::class;

    protected function getHeaderActions(): array
    {
        return [
            $this->importAction(),
            CreateAction::make(),
        ];
    }

    /**
     * Spec 002 PX-11: uvoz pacijenata iz CSV-a kroz postojeci PilotPatientImporter (deduplikacija,
     * probni prolaz, jedna transakcija, izvjestaj bez licnih podataka). Fajl sa podacima pacijenata
     * se brise ODMAH nakon obrade, i kad uvoz padne.
     */
    private function importAction(): Action
    {
        return Action::make('importPatients')
            ->label(PracticeLang::t('practice.import.action'))
            ->icon('heroicon-o-arrow-up-tray')
            ->color('gray')
            ->authorize('create', OrganizationPatientRecord::class)
            ->schema([
                FileUpload::make('file')
                    ->label(PracticeLang::t('practice.import.file'))
                    ->helperText(PracticeLang::t('practice.import.file_hint'))
                    ->disk('local')
                    ->directory('imports')
                    ->acceptedFileTypes(['text/csv', 'text/plain', 'application/vnd.ms-excel', 'application/csv'])
                    ->maxSize(10240)
                    ->required(),
                Toggle::make('dry_run')
                    ->label(PracticeLang::t('practice.import.dry_run'))
                    ->default(true),
            ])
            ->action(function (array $data): void {
                $file = is_string($data['file'] ?? null) ? $data['file'] : '';
                $dryRun = (bool) ($data['dry_run'] ?? true);

                try {
                    $report = app(PilotPatientImporter::class)->import(
                        (string) app(TenantContext::class)->id(),
                        Storage::disk('local')->path($file),
                        $dryRun,
                    );
                } catch (Throwable) {
                    Notification::make()->title(PracticeLang::t('practice.import.failed'))->danger()->send();

                    return;
                } finally {
                    Storage::disk('local')->delete($file);
                }

                Notification::make()
                    ->title(PracticeLang::t($dryRun ? 'practice.import.dry_run_done' : 'practice.import.done'))
                    ->body(PracticeLang::t('practice.import.report', [
                        'total' => $report->totalRows,
                        'imported' => $report->imported,
                        'invalid' => count($report->invalidRows),
                        'duplicates' => count($report->duplicateCandidates) + count($report->duplicateWithinCsv),
                    ]))
                    ->success()
                    ->persistent()
                    ->send();
            });
    }
}
