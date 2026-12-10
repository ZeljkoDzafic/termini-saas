<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\OrganizationPatientRecords\Pages;

use App\Domain\Crm\ClientTagService;
use App\Domain\Notifications\Marketing\MarketingConsentService;
use App\Filament\Practice\Resources\OrganizationPatientRecords\OrganizationPatientRecordResource;
use App\Filament\Practice\Resources\OrganizationPatientRecords\Schemas\OrganizationPatientRecordForm;
use App\Models\MarketingConsent;
use App\Models\OrganizationPatientRecord;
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

            // Marketinski pristanak ide kroz MarketingConsentService (zasebna tabela: verzija teksta, opoziv, audit);
            // zastavica `marketing_opt_in` se usklada u servisu pa se ovdje ne upisuje direktno.
            $wanted = ($data['marketing_opt_in'] ?? false) === true;
            unset($data['marketing_opt_in'], $data['marketing_opt_in_at']);
            $consents = app(MarketingConsentService::class);

            if ($wanted && ! $record->marketing_opt_in) {
                $consents->grantAll($record->patient_identity_id, MarketingConsent::SOURCE_PRACTICE);
            } elseif (! $wanted && $record->marketing_opt_in) {
                $consents->revokeAll($record->patient_identity_id);
            }

            if (($data['online_booking_blocked'] ?? false) !== true) {
                $data['booking_block_reason'] = null;
            }
        }

        return $data;
    }
}
