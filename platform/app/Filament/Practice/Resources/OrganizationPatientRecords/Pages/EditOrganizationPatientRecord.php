<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\OrganizationPatientRecords\Pages;

use App\Filament\Practice\Resources\OrganizationPatientRecords\OrganizationPatientRecordResource;
use App\Filament\Practice\Resources\OrganizationPatientRecords\Schemas\OrganizationPatientRecordForm;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Schema;

/**
 * T201. Forma je namjerno ogranicena na `local_record_number`/`status`
 * (Schemas\OrganizationPatientRecordForm::configureEdit) — `alerts_summary` je racunat klinicki
 * rezime (App\Domain\Clinical\Patient\PatientAlertsSummary::refresh()), nikad slobodno-tekstualno
 * uredjivo ovdje, a sifrovani identitet pripada globalnom PatientIdentity (van dosega ovog taska).
 * Nema DeleteAction — OrganizationPatientRecordPolicy nema `delete()` metodu (vidi
 * Tables\OrganizationPatientRecordsTable komentar).
 */
class EditOrganizationPatientRecord extends EditRecord
{
    protected static string $resource = OrganizationPatientRecordResource::class;

    public function form(Schema $schema): Schema
    {
        return OrganizationPatientRecordForm::configureEdit($schema);
    }
}
