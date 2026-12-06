<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Patient;

use App\Domain\Clinical\Shared\EncryptedBinary;
use App\Models\OrganizationPatientRecord;
use App\Models\PatientIdentity;

/**
 * T201 / data-model.md "Tri nivoa identiteta":
 *
 *  1. users — login identitet (van ovog servisa);
 *  2. patient_identities — globalni platformski identitet osobe (registerGlobalIdentity());
 *  3. organization_patient_records — zapis koji vodi KONKRETNA ordinacija (registerAtOrganization()).
 *
 * Pacijent moze postojati u vise ordinacija bez automatskog dijeljenja kartona — svaka
 * ordinacija dobija svoj organization_patient_records red (UNIQUE(organization_id,
 * patient_identity_id), schema.sql sekcija 05).
 */
final class PatientRegistrar
{
    /**
     * @param  array{legal_name?: ?string, date_of_birth?: ?string, national_id?: ?string, contact?: ?string}  $personal
     */
    public function registerGlobalIdentity(array $personal, ?string $userId = null): PatientIdentity
    {
        $nationalId = $personal['national_id'] ?? null;

        return PatientIdentity::create([
            'user_id' => $userId,
            'legal_name_enc' => EncryptedBinary::encrypt($personal['legal_name'] ?? null),
            'date_of_birth_enc' => EncryptedBinary::encrypt($personal['date_of_birth'] ?? null),
            'national_id_hash' => $nationalId !== null ? EncryptedBinary::deterministicHash($nationalId) : null,
            'contact_enc' => EncryptedBinary::encrypt($personal['contact'] ?? null),
        ]);
    }

    public function registerAtOrganization(
        PatientIdentity $identity,
        string $organizationId,
        ?string $localRecordNumber = null,
    ): OrganizationPatientRecord {
        return OrganizationPatientRecord::query()->firstOrCreate(
            ['organization_id' => $organizationId, 'patient_identity_id' => $identity->id],
            ['local_record_number' => $localRecordNumber, 'status' => 'active', 'alerts_summary' => []],
        );
    }

    /**
     * Najcesci put — registruje pacijenta na oba nivoa odjednom (npr. novi pacijent na recepciji).
     *
     * @param  array{legal_name?: ?string, date_of_birth?: ?string, national_id?: ?string, contact?: ?string}  $personal
     */
    public function register(
        array $personal,
        string $organizationId,
        ?string $userId = null,
        ?string $localRecordNumber = null,
    ): OrganizationPatientRecord {
        $identity = $this->registerGlobalIdentity($personal, $userId);

        return $this->registerAtOrganization($identity, $organizationId, $localRecordNumber);
    }
}
