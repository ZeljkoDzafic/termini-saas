<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\OrganizationPatientRecords\Pages;

use App\Domain\Clinical\Patient\PatientRegistrar;
use App\Filament\Practice\Resources\OrganizationPatientRecords\OrganizationPatientRecordResource;
use App\Filament\Practice\Resources\OrganizationPatientRecords\Schemas\OrganizationPatientRecordForm;
use App\Support\Tenancy\TenantContext;
use Filament\Resources\Pages\CreateRecord;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;

/**
 * T201. `legal_name`/`date_of_birth`/`national_id`/`contact` su VIRTUELNA polja forme
 * (Schemas\OrganizationPatientRecordForm::configureCreate) — NISU kolone na
 * OrganizationPatientRecord. handleRecordCreation() se override-uje (ne
 * mutateFormDataBeforeCreate) jer kreiranje NIKAD ne ide preko `static::getModel()::create()` —
 * App\Domain\Clinical\Patient\PatientRegistrar::register() je jedini ispravan nacin: kreira
 * globalni PatientIdentity I ovaj lokalni karton u istoj operaciji (isti razlog kao
 * App\Domain\Availability\ClosureService — domenski servis, ne generican Eloquent create).
 *
 * `user_id` se namjerno NE prosljedjuje (ostaje null) — osoba na recepciji koja unosi pacijenta
 * nije pacijent sam; login/portal nalog pacijenta (ako postoji) se povezuje kasnije, van dosega
 * ovog taska.
 */
class CreateOrganizationPatientRecord extends CreateRecord
{
    protected static string $resource = OrganizationPatientRecordResource::class;

    public function form(Schema $schema): Schema
    {
        return OrganizationPatientRecordForm::configureCreate($schema);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        return app(PatientRegistrar::class)->register(
            [
                'legal_name' => $this->stringOrNull($data['legal_name'] ?? null),
                'date_of_birth' => $this->stringOrNull($data['date_of_birth'] ?? null),
                'national_id' => $this->stringOrNull($data['national_id'] ?? null),
                'contact' => $this->stringOrNull($data['contact'] ?? null),
            ],
            (string) app(TenantContext::class)->id(),
            null,
            $this->stringOrNull($data['local_record_number'] ?? null),
        );
    }

    private function stringOrNull(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
