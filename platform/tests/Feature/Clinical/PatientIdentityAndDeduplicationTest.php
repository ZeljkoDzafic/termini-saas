<?php

declare(strict_types=1);

namespace Tests\Feature\Clinical;

use App\Domain\Clinical\Patient\Exceptions\MergeNotConfirmedException;
use App\Domain\Clinical\Patient\PatientDeduplicator;
use App\Domain\Clinical\Patient\PatientMerger;
use App\Domain\Clinical\Patient\PatientRegistrar;
use App\Models\AccessAuditLog;
use App\Models\OrganizationPatientRecord;
use App\Models\PatientIdentity;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Feature\Availability\Support\BookingFixtures;
use Tests\TestCase;

/**
 * T201/T202 (data-model.md "Tri nivoa identiteta", spec.md US-03 edge case "dupli profil
 * pacijenta"): dokazuje da PatientRegistrar drzi tacno jedan globalni patient_identities red po
 * osobi sa po jednim organization_patient_records redom po ordinaciji (UNIQUE(organization_id,
 * patient_identity_id)), da PatientDeduplicator NIKAD sam ne spaja kandidate — samo predlaze — i
 * da PatientMerger spajanje dozvoljava iskljucivo uz eksplicitnu ljudsku potvrdu, sa audit tragom
 * (FR-003).
 */
final class PatientIdentityAndDeduplicationTest extends TestCase
{
    use BookingFixtures;
    use DatabaseTransactions;

    public function test_patient_has_one_global_identity_and_one_record_per_organization(): void
    {
        $organizationA = $this->makeOrganization();
        $organizationB = $this->makeOrganization();

        $registrar = new PatientRegistrar;

        $identity = $registrar->registerGlobalIdentity([
            'legal_name' => 'Amina Hodzic',
            'date_of_birth' => '1990-05-01',
            'national_id' => '1234567890123',
        ]);

        app(TenantContext::class)->set($organizationA->id);
        $recordA = $registrar->registerAtOrganization($identity, $organizationA->id);

        app(TenantContext::class)->set($organizationB->id);
        $recordB = $registrar->registerAtOrganization($identity, $organizationB->id);

        // Tacno jedan globalni identitet...
        $this->assertSame(1, PatientIdentity::query()->where('id', $identity->id)->count());

        // ...ali dva odvojena organization_patient_records reda, po jedan za svaku ordinaciju.
        $this->assertNotSame($recordA->id, $recordB->id);
        $this->assertSame($recordA->patient_identity_id, $recordB->patient_identity_id);

        $records = OrganizationPatientRecord::withoutTenantScope()
            ->where('patient_identity_id', $recordA->patient_identity_id)
            ->get();

        $this->assertCount(2, $records);
        $this->assertTrue($records->pluck('organization_id')->contains($organizationA->id));
        $this->assertTrue($records->pluck('organization_id')->contains($organizationB->id));
    }

    public function test_register_at_organization_is_idempotent_and_never_duplicates(): void
    {
        $organization = $this->makeOrganization();
        app(TenantContext::class)->set($organization->id);

        $registrar = new PatientRegistrar;
        $identity = $registrar->registerGlobalIdentity(['legal_name' => 'Test Pacijent']);

        $first = $registrar->registerAtOrganization($identity, $organization->id);
        $second = $registrar->registerAtOrganization($identity, $organization->id);

        // firstOrCreate() sprijecava duplikat graciozno — isti red, ne greska, ne drugi red.
        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, OrganizationPatientRecord::withoutTenantScope()
            ->where('organization_id', $organization->id)
            ->where('patient_identity_id', $identity->id)
            ->count());
    }

    public function test_unique_constraint_rejects_duplicate_organization_patient_record(): void
    {
        $organization = $this->makeOrganization();
        app(TenantContext::class)->set($organization->id);

        $registrar = new PatientRegistrar;
        $identity = $registrar->registerGlobalIdentity(['legal_name' => 'Test Pacijent']);
        $registrar->registerAtOrganization($identity, $organization->id);

        $this->expectException(QueryException::class);

        // Direktan create() (ne firstOrCreate) — mora pasti na UNIQUE(organization_id,
        // patient_identity_id) iz migracije, dokazujuci da je constraint stvarno tu, ne samo u
        // servisnom sloju.
        OrganizationPatientRecord::query()->create([
            'organization_id' => $organization->id,
            'patient_identity_id' => $identity->id,
            'status' => 'active',
            'alerts_summary' => [],
        ]);
    }

    public function test_deduplicator_finds_candidate_by_national_id_but_never_merges(): void
    {
        $registrar = new PatientRegistrar;

        $identityA = $registrar->registerGlobalIdentity(['legal_name' => 'Amina Hodzic', 'national_id' => '1234567890123']);
        $identityB = $registrar->registerGlobalIdentity(['legal_name' => 'Amina Hodzic', 'national_id' => '1234567890123']);

        $deduplicator = new PatientDeduplicator;
        $candidates = $deduplicator->findCandidates(nationalId: '1234567890123', excludePatientIdentityId: $identityA->id);

        $this->assertCount(1, $candidates);
        $this->assertSame($identityB->id, $candidates[0]->patientIdentityId);
        $this->assertSame(1.0, $candidates[0]->score);
        $this->assertSame(['national_id'], $candidates[0]->matchedOn);

        // Kljucna T202 tvrdnja: pronalazenje kandidata je READ-ONLY — oba identiteta i dalje
        // postoje odvojeno, niko nije automatski spojen.
        $this->assertSame(2, PatientIdentity::query()->whereIn('id', [$identityA->id, $identityB->id])->count());
    }

    public function test_deduplicator_finds_candidate_by_name_similarity_and_date_of_birth(): void
    {
        $registrar = new PatientRegistrar;

        $identityA = $registrar->registerGlobalIdentity(['legal_name' => 'Amina Hodzic', 'date_of_birth' => '1990-05-01']);
        $identityB = $registrar->registerGlobalIdentity(['legal_name' => 'Amina Hodzić', 'date_of_birth' => '1990-05-01']);

        $deduplicator = new PatientDeduplicator;
        $candidates = $deduplicator->findCandidates(
            legalName: 'Amina Hodzic',
            dateOfBirth: '1990-05-01',
            excludePatientIdentityId: $identityA->id,
        );

        $this->assertCount(1, $candidates);
        $this->assertSame($identityB->id, $candidates[0]->patientIdentityId);
        $this->assertSame(['name_similarity', 'date_of_birth'], $candidates[0]->matchedOn);
    }

    public function test_deduplicator_does_not_match_different_date_of_birth(): void
    {
        $registrar = new PatientRegistrar;

        $identityA = $registrar->registerGlobalIdentity(['legal_name' => 'Amina Hodzic', 'date_of_birth' => '1990-05-01']);
        $registrar->registerGlobalIdentity(['legal_name' => 'Amina Hodzic', 'date_of_birth' => '1985-01-01']);

        $deduplicator = new PatientDeduplicator;
        $candidates = $deduplicator->findCandidates(
            legalName: 'Amina Hodzic',
            dateOfBirth: '1990-05-01',
            excludePatientIdentityId: $identityA->id,
        );

        $this->assertCount(0, $candidates);
    }

    public function test_merger_throws_without_explicit_confirmation(): void
    {
        $registrar = new PatientRegistrar;
        $survivor = $registrar->registerGlobalIdentity(['legal_name' => 'Amina Hodzic']);
        $duplicate = $registrar->registerGlobalIdentity(['legal_name' => 'Amina Hodzic']);

        $merger = new PatientMerger;

        $this->expectException(MergeNotConfirmedException::class);
        $merger->merge($survivor->id, $duplicate->id, '', 'pokusaj bez potvrde');
    }

    public function test_confirmed_merge_moves_organization_records_and_writes_audit_trail(): void
    {
        $organizationB = $this->makeOrganization();
        $user = User::create([]);

        $registrar = new PatientRegistrar;
        $survivor = $registrar->registerGlobalIdentity(['legal_name' => 'Amina Hodzic']);
        $duplicate = $registrar->registerGlobalIdentity(['legal_name' => 'Amina Hodzic']);

        // Duplikat je registrovan u organizaciji B; prezivjeli tamo nema zapis, pa se ocekuje
        // uspjesan transfer bez konflikta.
        app(TenantContext::class)->set($organizationB->id);
        $duplicateRecord = $registrar->registerAtOrganization($duplicate, $organizationB->id);

        $merger = new PatientMerger;
        $result = $merger->merge($survivor->id, $duplicate->id, $user->id, 'Dupli profil potvrdjen na recepciji');

        $this->assertSame($survivor->id, $result->id);

        $movedRecord = OrganizationPatientRecord::withoutTenantScope()->findOrFail($duplicateRecord->id);
        $this->assertSame($survivor->id, $movedRecord->patient_identity_id);

        $auditRow = AccessAuditLog::query()
            ->where('action', 'patient_merge')
            ->where('patient_identity_id', $survivor->id)
            ->first();

        $this->assertNotNull($auditRow);
        $this->assertSame($user->id, $auditRow->actor_user_id);
        $this->assertSame('confirmed', $auditRow->result);
        $this->assertSame('Dupli profil potvrdjen na recepciji', $auditRow->purpose);
        $this->assertSame($duplicate->id, $auditRow->resource_id);

        /** @var list<string> $moved */
        $moved = $auditRow->context['moved_organization_patient_record_ids'];
        $this->assertContains($duplicateRecord->id, $moved);

        $history = $merger->history($survivor->id);
        $this->assertCount(1, $history);
    }

    public function test_confirmed_merge_skips_record_that_would_violate_unique_constraint(): void
    {
        $organization = $this->makeOrganization();
        $user = User::create([]);
        app(TenantContext::class)->set($organization->id);

        $registrar = new PatientRegistrar;
        $survivor = $registrar->registerGlobalIdentity(['legal_name' => 'Amina Hodzic']);
        $duplicate = $registrar->registerGlobalIdentity(['legal_name' => 'Amina Hodzic']);

        // I prezivjeli i duplikat vec imaju zapis u ISTOJ organizaciji -> transfer bi prekrsio
        // UNIQUE(organization_id, patient_identity_id), pa PatientMerger mora preskociti taj red
        // umjesto da baci gresku ili tiho prepise podatke.
        $registrar->registerAtOrganization($survivor, $organization->id);
        $duplicateRecord = $registrar->registerAtOrganization($duplicate, $organization->id);

        $merger = new PatientMerger;
        $merger->merge($survivor->id, $duplicate->id, $user->id, 'test konflikt');

        $unchangedRecord = OrganizationPatientRecord::withoutTenantScope()->findOrFail($duplicateRecord->id);
        $this->assertSame($duplicate->id, $unchangedRecord->patient_identity_id);

        $auditRow = AccessAuditLog::query()
            ->where('action', 'patient_merge')
            ->where('resource_id', $duplicate->id)
            ->first();

        $this->assertNotNull($auditRow);

        /** @var list<string> $skipped */
        $skipped = $auditRow->context['skipped_due_to_conflict_ids'];
        $this->assertContains($duplicateRecord->id, $skipped);

        /** @var list<string> $moved */
        $moved = $auditRow->context['moved_organization_patient_record_ids'];
        $this->assertNotContains($duplicateRecord->id, $moved);
    }
}
