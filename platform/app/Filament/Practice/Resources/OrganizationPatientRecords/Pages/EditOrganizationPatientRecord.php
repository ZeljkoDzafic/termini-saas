<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\OrganizationPatientRecords\Pages;

use App\Domain\Crm\ClientTagService;
use App\Filament\Practice\Resources\OrganizationPatientRecords\OrganizationPatientRecordResource;
use App\Filament\Practice\Resources\OrganizationPatientRecords\Schemas\OrganizationPatientRecordForm;
use App\Models\OrganizationPatientRecord;
use Carbon\CarbonImmutable;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Schema;

/**
 * T201. Forma: `local_record_number`/`status` + CRM (oznake, pristanak za marketing, blokada online
 * zakazivanja) — Schemas\OrganizationPatientRecordForm::configureEdit. `alerts_summary` je racunat
 * klinicki rezime (App\Domain\Clinical\Patient\PatientAlertsSummary::refresh()), nikad slobodno-
 * tekstualno uredjivo ovdje, a sifrovani identitet pripada globalnom PatientIdentity. Nema
 * DeleteAction — OrganizationPatientRecordPolicy nema `delete()` metodu.
 */
class EditOrganizationPatientRecord extends EditRecord
{
    protected static string $resource = OrganizationPatientRecordResource::class;

    public function form(Schema $schema): Schema
    {
        return OrganizationPatientRecordForm::configureEdit($schema);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $record = $this->getRecord();
        $data['tag_ids'] = $record instanceof OrganizationPatientRecord ? app(ClientTagService::class)->tagIdsFor($record) : [];

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $record = $this->getRecord();
        $tagIds = $data['tag_ids'] ?? [];
        unset($data['tag_ids']);

        if ($record instanceof OrganizationPatientRecord) {
            app(ClientTagService::class)->sync($record, array_values(array_filter(is_array($tagIds) ? $tagIds : [], 'is_string')));

            // Pristanak se evidentira s datumom; opoziv ga brise. Rucna blokada trazi razlog; ukidanje cisti razlog.
            if (($data['marketing_opt_in'] ?? false) === true && ! $record->marketing_opt_in) {
                $data['marketing_opt_in_at'] = CarbonImmutable::now();
            } elseif (($data['marketing_opt_in'] ?? false) !== true) {
                $data['marketing_opt_in_at'] = null;
            }

            if (($data['online_booking_blocked'] ?? false) !== true) {
                $data['booking_block_reason'] = null;
            }
        }

        return $data;
    }
}
