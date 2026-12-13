<?php

declare(strict_types=1);

namespace App\Domain\Consent;

use App\Models\Organization;
use App\Models\PracticeRelationship;
use App\Support\Tenancy\CrossTenantAccess;
use Illuminate\Support\Facades\DB;

/**
 * Kojim ordinacijama pacijent smije dati saglasnost: aktivnim ordinacijama koje su javno u
 * imeniku i onima sa kojima vec ima odnos. Isto pravilo za web portal i API (mobilna aplikacija),
 * da se saglasnost ne moze dati ordinaciji koja nije aktivna ni vidljiva (npr. tek registrovana,
 * jos neodobrena) samo zato sto neko zna njen UUID.
 */
final class ShareableOrganizations
{
    /**
     * @return array<string, string> id => javni naziv, sortirano po nazivu
     */
    public function forPatient(string $patientIdentityId): array
    {
        $listed = DB::table('locations')->where('public_listed', true)->distinct()->pluck('organization_id')->all();
        // `practice_relationships.patient_own_read`: klijent vidi samo vlastite odnose (termini.patient_identity_id).
        $related = CrossTenantAccess::forPatient($patientIdentityId, static fn (): array => PracticeRelationship::withoutTenantScope()
            ->where('patient_identity_id', $patientIdentityId)
            ->where('status', 'active')
            ->pluck('organization_id')
            ->all());
        $ids = array_values(array_unique(array_filter([...$listed, ...$related], 'is_string')));

        $options = [];

        foreach (Organization::query()->whereIn('id', $ids)->where('status', 'active')->orderBy('public_name')->get(['id', 'public_name']) as $organization) {
            $options[(string) $organization->id] = $organization->public_name;
        }

        return $options;
    }

    public function allows(string $patientIdentityId, string $organizationId): bool
    {
        return array_key_exists($organizationId, $this->forPatient($patientIdentityId));
    }
}
