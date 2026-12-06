<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Domain\Clinical\Record\EncounterService;
use App\Domain\Clinical\Shared\EncryptedBinary;
use App\Domain\Identity\CurrentUserContext;
use App\Enums\ClinicalRecordStatus;
use App\Filament\Practice\Resources\Encounters\Pages\CreateEncounter;
use App\Filament\Practice\Resources\Encounters\Pages\EditEncounter;
use App\Filament\Practice\Resources\Encounters\Pages\ListEncounters;
use App\Models\Encounter;
use App\Models\Location;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\OrganizationPatientRecord;
use App\Models\PatientIdentity;
use App\Models\PracticeRelationship;
use App\Models\Provider;
use App\Models\ProviderEngagement;
use App\Models\User;
use App\Support\Authorization\Role;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * tasks.md T204 — Filament "Practice" panel resurs za klinicki susret
 * (App\Filament\Practice\Resources\Encounters\EncounterResource), na vrh vec dokazanog
 * App\Domain\Clinical\Record\EncounterService (vidi
 * tests/Feature/Clinical/EncounterAndSignedRecordVersioningTest za servisni nivo iste garancije).
 *
 * Dokazuje:
 *   (a) tenant izolacija kroz ListEncounters — owner_admin ordinacije A vidi sopstveni susret,
 *       ne susret ordinacije B;
 *   (b) kreiranje kroz CreateEncounter ide preko EncounterService::open() (uvijek 'draft', sa
 *       organization_id iz TenantContext);
 *   (c) Ustav §4: POTPISAN susret se ne moze urediti kroz Filament — "Uredi" dugme u tabeli je
 *       sakriveno (EncounterPolicy::update() vraca false za status Signed/Corrected), i direktan
 *       pokusaj otvaranja /edit stranice vraca HTTP 403 (EditRecord::mount() ->
 *       abort_unless(canEdit(...), 403) — Livewire::test() na "full page" komponenti stvarno ide
 *       kroz HTTP kernel/exception handler, pa se to provjerava preko assertForbidden() na
 *       vracenom odgovoru, ne preko expectException()) — provjereno pokretanjem oba puta, ne
 *       pretpostavljeno;
 *   (d) kontrastni slucaj: DRAFT susret i dalje ima vidljivo "Uredi" dugme i izmjena se stvarno
 *       upisuje (dokaz da (c) blokira zbog STATUSA, ne zbog opste autorizacione greske).
 */
final class PracticeEncounterResourceTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('practice'));
    }

    public function test_owner_admin_sees_own_encounter_but_not_other_organizations_encounter(): void
    {
        [$organizationA, $userA] = $this->makeOwnerAdmin();
        [$organizationB] = $this->makeOwnerAdmin();

        $encounterA = $this->makeEncounterFor($organizationA);
        $encounterB = $this->makeEncounterFor($organizationB);

        $this->actingAs($userA);
        app(TenantContext::class)->set($organizationA->id);
        app(CurrentUserContext::class)->set($userA->id);

        Livewire::test(ListEncounters::class)
            ->assertCanSeeTableRecords([$encounterA])
            ->assertCanNotSeeTableRecords([$encounterB]);
    }

    public function test_creating_encounter_through_form_goes_through_encounter_service(): void
    {
        [$organization, $user] = $this->makeOwnerAdmin();
        $location = $this->makeLocationFor($organization);
        [$provider] = $this->makeEngagedProviderFor($organization, $location);
        $patient = $this->makePatientWithRelationshipFor($organization);

        $this->actingAs($user);
        app(TenantContext::class)->set($organization->id);
        app(CurrentUserContext::class)->set($user->id);

        Livewire::test(CreateEncounter::class)
            ->fillForm([
                'patient_identity_id' => $patient->id,
                'provider_id' => $provider->id,
                'location_id' => $location->id,
                'started_at' => '2026-08-01 09:00:00',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('encounters', [
            'organization_id' => $organization->id,
            'patient_identity_id' => $patient->id,
            'provider_id' => $provider->id,
            'location_id' => $location->id,
            'status' => ClinicalRecordStatus::Draft->value,
        ]);
    }

    public function test_signed_encounter_edit_action_is_hidden_and_edit_page_rejects_navigation(): void
    {
        [$organization, $user] = $this->makeOwnerAdmin();
        $location = $this->makeLocationFor($organization);
        [$provider] = $this->makeEngagedProviderFor($organization, $location);
        $patient = $this->makePatientWithRelationshipFor($organization);

        $this->actingAs($user);
        app(TenantContext::class)->set($organization->id);
        app(CurrentUserContext::class)->set($user->id);

        $encounterService = new EncounterService;
        $encounter = $encounterService->open($organization->id, $patient->id, $provider->id, $location->id);
        $encounterService->close($encounter);
        $signed = $encounterService->sign($encounter);

        $this->assertSame(ClinicalRecordStatus::Signed, $signed->status);

        Livewire::test(ListEncounters::class)
            ->assertTableActionHidden('edit', $signed);

        // EditRecord::mount() -> abort_unless(canEdit(...), 403) baca HttpException, ali
        // Livewire::test() na "full page" komponenti stvarno prolazi kroz (fake) HTTP
        // request/exception handler (RequestBroker::temporarilyDisableExceptionHandlingAndMiddleware
        // eksplicitno IZUZIMA HttpException/AuthorizationException iz "without handling", pa se
        // renderuju normalno u HTTP odgovor) — zato se provjerava preko assertForbidden(), ne
        // preko expectException(), sto je i eksperimentalno potvrdjeno pokretanjem ovog testa.
        Livewire::test(EditEncounter::class, ['record' => $signed->getRouteKey()])
            ->assertForbidden();
    }

    public function test_draft_encounter_edit_action_is_visible_and_update_persists_through_versioned_record_service(): void
    {
        [$organization, $user] = $this->makeOwnerAdmin();
        $location = $this->makeLocationFor($organization);
        [$provider] = $this->makeEngagedProviderFor($organization, $location);
        $patient = $this->makePatientWithRelationshipFor($organization);

        $this->actingAs($user);
        app(TenantContext::class)->set($organization->id);
        app(CurrentUserContext::class)->set($user->id);

        $encounter = (new EncounterService)->open($organization->id, $patient->id, $provider->id, $location->id);

        $this->assertSame(ClinicalRecordStatus::Draft, $encounter->status);

        Livewire::test(ListEncounters::class)
            ->assertTableActionVisible('edit', $encounter);

        Livewire::test(EditEncounter::class, ['record' => $encounter->getRouteKey()])
            ->fillForm([
                'location_id' => null,
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $fresh = $encounter->fresh();
        $this->assertNotNull($fresh);
        $this->assertNull($fresh->location_id);
    }

    /**
     * @return array{0: Organization, 1: User}
     */
    private function makeOwnerAdmin(): array
    {
        $organization = Organization::create([
            'legal_name' => 'Ordinacija d.o.o. '.Str::random(6),
            'public_name' => 'Ordinacija',
            'country_code' => 'BA',
        ]);

        $user = User::create([
            'email' => 'owner-'.Str::random(8).'@example.test',
            'password_hash' => bcrypt('secret'),
            'locale' => 'bs',
        ]);

        OrganizationMembership::create([
            'organization_id' => $organization->id,
            'user_id' => $user->id,
            'role' => Role::OwnerAdmin->value,
            'active_from' => now()->subDay()->toDateString(),
        ]);

        return [$organization, $user];
    }

    private function makeLocationFor(Organization $organization): Location
    {
        return app(TenantContext::class)->runFor(
            $organization->id,
            fn (): Location => Location::create([
                'organization_id' => $organization->id,
                'name' => 'Ordinacija '.Str::random(4),
                'timezone' => 'Europe/Sarajevo',
            ]),
        );
    }

    /**
     * @return array{0: Provider, 1: ProviderEngagement}
     */
    private function makeEngagedProviderFor(Organization $organization, Location $location): array
    {
        $provider = Provider::create([
            'display_name' => 'Dr. Test '.Str::random(6),
        ]);

        $engagement = app(TenantContext::class)->runFor(
            $organization->id,
            fn (): ProviderEngagement => ProviderEngagement::create([
                'provider_id' => $provider->id,
                'organization_id' => $organization->id,
                'location_id' => $location->id,
                'relationship_type' => 'employed',
                'starts_on' => CarbonImmutable::now()->subYear()->toDateString(),
            ]),
        );

        return [$provider, $engagement];
    }

    /**
     * `PracticeRelationship` (status active) je namjerno kreirana ovdje —
     * App\Support\Authorization\AccessEvaluator::evaluateCareRelationship() zahtijeva SOPSTVENI
     * odnos ordinacije sa pacijentom (ili aktivan ConsentGrant) prije nego dozvoli update() bilo
     * kojeg pacijent-scoped resursa (Ustav §3), isti obrazac fixture-a kao
     * PracticeOrganizationPatientRecordResourceTest — sam PatientRegistrar::register() namjerno
     * NE kreira taj odnos. `OrganizationPatientRecord` je takodje kreiran da pacijent stvarno
     * zavrsi u Schemas\EncounterForm::patientOptions() listi (isti izvor kao stvarna forma).
     */
    private function makePatientWithRelationshipFor(Organization $organization): PatientIdentity
    {
        $identity = PatientIdentity::create([
            'legal_name_enc' => EncryptedBinary::encrypt('Pacijent '.Str::random(6)),
        ]);

        app(TenantContext::class)->runFor($organization->id, function () use ($organization, $identity): void {
            PracticeRelationship::create([
                'organization_id' => $organization->id,
                'patient_identity_id' => $identity->id,
                'status' => 'active',
            ]);

            OrganizationPatientRecord::create([
                'organization_id' => $organization->id,
                'patient_identity_id' => $identity->id,
                'status' => 'active',
            ]);
        });

        return $identity;
    }

    private function makeEncounterFor(Organization $organization): Encounter
    {
        $location = $this->makeLocationFor($organization);
        [$provider] = $this->makeEngagedProviderFor($organization, $location);
        $patient = $this->makePatientWithRelationshipFor($organization);

        return app(TenantContext::class)->runFor(
            $organization->id,
            fn (): Encounter => (new EncounterService)->open($organization->id, $patient->id, $provider->id, $location->id),
        );
    }
}
