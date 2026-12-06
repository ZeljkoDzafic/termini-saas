<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\OrganizationPatientRecords\Pages;

use App\Filament\Practice\Resources\OrganizationPatientRecords\OrganizationPatientRecordResource;
use App\Filament\Practice\Resources\OrganizationPatientRecords\Widgets\PatientOverviewWidget;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

/**
 * Prikaz kartona klijenta — Schemas\OrganizationPatientRecordInfolist (upozorenja na vrhu,
 * dekriptovan identitet) i pregled (sljedeci termin, zadnja posjeta, dug, istorija).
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

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make(),
        ];
    }
}
