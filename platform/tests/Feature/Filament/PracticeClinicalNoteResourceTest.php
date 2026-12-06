<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Domain\Clinical\Record\ClinicalNoteService;
use App\Domain\Clinical\Shared\EncryptedBinary;
use App\Domain\Identity\CurrentUserContext;
use App\Enums\ClinicalRecordStatus;
use App\Filament\Practice\Resources\ClinicalNotes\Pages\CreateClinicalNote;
use App\Filament\Practice\Resources\ClinicalNotes\Pages\EditClinicalNote;
use App\Filament\Practice\Resources\ClinicalNotes\Pages\ListClinicalNotes;
use App\Models\ClinicalNote;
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
 * tasks.md T204 — Filament "Practice" panel resurs za versionisanu kliničku bilješku
 * (App\Filament\Practice\Resources\ClinicalNotes\ClinicalNoteResource), na vrh vec dokazanog
 * App\Domain\Clinical\Record\ClinicalNoteService (vidi
 * tests/Feature/Clinical/EncounterAndSignedRecordVersioningTest za servisni nivo iste garancije).
 *
 * Dokazuje:
 *   (a) tenant izolacija kroz ListClinicalNotes;
 *   (b) "Potpiši" tabelarna akcija (vidljiva SAMO na 'draft' biljeskama) prevodi biljesku u
 *       'signed' preko ClinicalNoteService::sign();
 *   (c) Ustav §4: POTPISANA biljeska se ne moze urediti kroz regularnu Filament Edit stranicu —
 *       "Uredi" dugme u tabeli je sakriveno, i direktan pokusaj otvaranja /edit stranice vraca HTTP
 *       403 (provjereno preko assertForbidden() na Livewire::test() odgovoru — "full page"
 *       Livewire komponente stvarno prolaze kroz fake HTTP/exception-handler ciklus, vidi
 *       PracticeEncounterResourceTest za detaljno objasnjenje) — provjereno pokretanjem, ne
 *       pretpostavljeno;
 *   (d) "Ispravi" tabelarna akcija (vidljiva SAMO na 'signed' biljeskama — JEDINI nacin da se
 *       sadrzaj potpisane biljeske promijeni) pravi NOVI red sa supersedes_id preko
 *       ClinicalNoteService::correct(), original ostaje bajt-identican osim status kolone.
 */
final class PracticeClinicalNoteResourceTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('practice'));
    }

    public function test_owner_admin_sees_own_clinical_note_but_not_other_organizations_clinical_note(): void
    {
        [$organizationA, $userA] = $this->makeOwnerAdmin();
        [$organizationB] = $this->makeOwnerAdmin();

        $noteA = $this->makeDraftNoteFor($organizationA);
        $noteB = $this->makeDraftNoteFor($organizationB);

        $this->actingAs($userA);
        app(TenantContext::class)->set($organizationA->id);
        app(CurrentUserContext::class)->set($userA->id);

        Livewire::test(ListClinicalNotes::class)
            ->assertCanSeeTableRecords([$noteA])
            ->assertCanNotSeeTableRecords([$noteB]);
    }

    public function test_creating_clinical_note_through_form_encrypts_content_via_clinical_note_service(): void
    {
        [$organization, $user] = $this->makeOwnerAdmin();
        $location = $this->makeLocationFor($organization);
        [$provider] = $this->makeEngagedProviderFor($organization, $location);
        $patient = $this->makePatientWithRelationshipFor($organization);

        $this->actingAs($user);
        app(TenantContext::class)->set($organization->id);
        app(CurrentUserContext::class)->set($user->id);

        Livewire::test(CreateClinicalNote::class)
            ->fillForm([
                'patient_identity_id' => $patient->id,
                'author_provider_id' => $provider->id,
                'note_type' => 'progress',
                'content' => 'Prvobitni sadržaj bilješke',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $created = ClinicalNote::query()
            ->where('organization_id', $organization->id)
            ->where('patient_identity_id', $patient->id)
            ->firstOrFail();

        $this->assertSame(ClinicalRecordStatus::Draft, $created->status);

        // `content_enc` bytea dolazi iz PDO kao STREAM RESURS — citanje ga POTROSI (pointer ide na
        // EOF), pa se ovdje namjerno koriste DVIJE ODVOJENE svjeze instance (jedna po provjeri) da
        // provjera plaintext-a (EncryptedBinary::normalize) ne isprazni resurs prije nego sto
        // ClinicalNoteService::decryptContent() na istom modelu pokusa da ga dekriptuje.
        $rawCheck = ClinicalNote::query()->findOrFail($created->id);
        $this->assertNotSame('Prvobitni sadržaj bilješke', EncryptedBinary::normalize($rawCheck->content_enc));

        $decryptCheck = ClinicalNote::query()->findOrFail($created->id);
        $this->assertSame('Prvobitni sadržaj bilješke', app(ClinicalNoteService::class)->decryptContent($decryptCheck));
    }

    public function test_sign_action_moves_draft_note_to_signed_status(): void
    {
        [$organization, $user] = $this->makeOwnerAdmin();
        $location = $this->makeLocationFor($organization);
        [$provider] = $this->makeEngagedProviderFor($organization, $location);
        $patient = $this->makePatientWithRelationshipFor($organization);

        $this->actingAs($user);
        app(TenantContext::class)->set($organization->id);
        app(CurrentUserContext::class)->set($user->id);

        $note = app(TenantContext::class)->runFor(
            $organization->id,
            fn (): ClinicalNote => app(ClinicalNoteService::class)->draft(
                $organization->id,
                $patient->id,
                $provider->id,
                'progress',
                'Sadržaj prije potpisa',
            ),
        );

        $this->assertSame(ClinicalRecordStatus::Draft, $note->status);

        Livewire::test(ListClinicalNotes::class)
            ->callTableAction('sign', $note)
            ->assertNotified('Bilješka potpisana');

        $fresh = $note->fresh();
        $this->assertNotNull($fresh);
        $this->assertSame(ClinicalRecordStatus::Signed, $fresh->status);
        $this->assertNotNull($fresh->signed_at);
    }

    public function test_signed_note_edit_action_is_hidden_and_edit_page_rejects_navigation(): void
    {
        [$organization, $user] = $this->makeOwnerAdmin();
        $signed = $this->makeSignedNoteFor($organization);

        $this->actingAs($user);
        app(TenantContext::class)->set($organization->id);
        app(CurrentUserContext::class)->set($user->id);

        Livewire::test(ListClinicalNotes::class)
            ->assertTableActionHidden('edit', $signed)
            ->assertTableActionHidden('sign', $signed)
            ->assertTableActionVisible('correct', $signed);

        Livewire::test(EditClinicalNote::class, ['record' => $signed->getRouteKey()])
            ->assertForbidden();
    }

    public function test_correct_action_on_signed_note_creates_new_row_with_supersedes_id(): void
    {
        [$organization, $user] = $this->makeOwnerAdmin();
        $location = $this->makeLocationFor($organization);
        [, $engagementB] = $this->makeEngagedProviderFor($organization, $location);
        $correctorProvider = Provider::query()->findOrFail($engagementB->provider_id);
        $signed = $this->makeSignedNoteFor($organization);

        $this->actingAs($user);
        app(TenantContext::class)->set($organization->id);
        app(CurrentUserContext::class)->set($user->id);

        Livewire::test(ListClinicalNotes::class)
            ->callTableAction('correct', $signed, data: [
                'author_provider_id' => $correctorProvider->id,
                'new_content' => 'Ispravljeni sadržaj bilješke',
            ])
            ->assertNotified('Korekcija sačuvana kao nova verzija bilješke');

        $originalFresh = ClinicalNote::query()->findOrFail($signed->id);
        $this->assertSame(ClinicalRecordStatus::Corrected, $originalFresh->status);

        $corrected = ClinicalNote::query()->where('supersedes_id', $signed->id)->firstOrFail();
        $this->assertNotSame($signed->id, $corrected->id);
        $this->assertSame(ClinicalRecordStatus::Signed, $corrected->status);
        $this->assertSame($correctorProvider->id, $corrected->author_provider_id);
        $this->assertSame('Ispravljeni sadržaj bilješke', app(ClinicalNoteService::class)->decryptContent($corrected));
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
     * PracticeOrganizationPatientRecordResourceTest. `OrganizationPatientRecord` je takodje
     * kreiran da pacijent stvarno zavrsi u Schemas\ClinicalNoteForm::patientOptions() listi.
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

    private function makeDraftNoteFor(Organization $organization): ClinicalNote
    {
        $location = $this->makeLocationFor($organization);
        [$provider] = $this->makeEngagedProviderFor($organization, $location);
        $patient = $this->makePatientWithRelationshipFor($organization);

        return app(TenantContext::class)->runFor(
            $organization->id,
            fn (): ClinicalNote => app(ClinicalNoteService::class)->draft(
                $organization->id,
                $patient->id,
                $provider->id,
                'progress',
                'Sadržaj bilješke',
            ),
        );
    }

    private function makeSignedNoteFor(Organization $organization): ClinicalNote
    {
        $note = $this->makeDraftNoteFor($organization);

        return app(TenantContext::class)->runFor(
            $organization->id,
            fn (): ClinicalNote => app(ClinicalNoteService::class)->sign($note),
        );
    }
}
