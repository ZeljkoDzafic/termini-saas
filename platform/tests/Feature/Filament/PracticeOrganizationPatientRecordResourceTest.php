<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Domain\Clinical\Shared\EncryptedBinary;
use App\Domain\Identity\CurrentUserContext;
use App\Filament\Practice\Resources\OrganizationPatientRecords\Pages\CreateOrganizationPatientRecord;
use App\Filament\Practice\Resources\OrganizationPatientRecords\Pages\ListOrganizationPatientRecords;
use App\Filament\Practice\Resources\OrganizationPatientRecords\Pages\ViewOrganizationPatientRecord;
use App\Models\ChannelOptInToken;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\OrganizationPatientRecord;
use App\Models\PatientIdentity;
use App\Models\PracticeRelationship;
use App\Models\User;
use App\Support\Authorization\Role;
use App\Support\Tenancy\TenantContext;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * tasks.md T201 — Filament "Practice" panel resurs za lokalni karton pacijenta
 * (App\Filament\Practice\Resources\OrganizationPatientRecords\OrganizationPatientRecordResource).
 *
 * Isti obrazac kao PracticeLocationClosureResourceTest: Livewire::test() ne prolazi kroz HTTP
 * kernel, pa se tenant/auth kontekst postavlja rucno.
 *
 * Dokazuje:
 *   (a) owner_admin sa AKTIVNIM clanstvom u organizaciji A vidi sopstveni karton kroz
 *       ListOrganizationPatientRecords ali NE karton organizacije B — tenant izolacija kroz
 *       Filament resurs/tabelu;
 *   (b) kreiranje kroz CreateOrganizationPatientRecord stvarno poziva
 *       App\Domain\Clinical\Patient\PatientRegistrar::register() — rezultat je I novi
 *       PatientIdentity red I novi OrganizationPatientRecord red, povezani preko
 *       patient_identity_id, nikad direktan OrganizationPatientRecord::create();
 *   (c) neprazan alerts_summary (App\Domain\Clinical\Patient\PatientAlertsSummary) se prikazuje
 *       na vrhu ViewOrganizationPatientRecord stranice.
 */
final class PracticeOrganizationPatientRecordResourceTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('practice'));
    }

    public function test_owner_admin_sees_own_record_but_not_other_organizations_record(): void
    {
        [$organizationA, $userA] = $this->makeOwnerAdmin();
        [$organizationB] = $this->makeOwnerAdmin();

        $recordA = $this->createRecordFor($organizationA);
        $recordB = $this->createRecordFor($organizationB);

        $this->actingAs($userA);
        app(TenantContext::class)->set($organizationA->id);
        app(CurrentUserContext::class)->set($userA->id);

        Livewire::test(ListOrganizationPatientRecords::class)
            ->assertCanSeeTableRecords([$recordA])
            ->assertCanNotSeeTableRecords([$recordB]);
    }

    public function test_creating_via_form_calls_patient_registrar_and_creates_identity_and_record(): void
    {
        [$organization, $user] = $this->makeOwnerAdmin();

        $this->actingAs($user);
        app(TenantContext::class)->set($organization->id);
        app(CurrentUserContext::class)->set($user->id);

        $nationalId = (string) Str::random(10);

        Livewire::test(CreateOrganizationPatientRecord::class)
            ->fillForm([
                'legal_name' => 'Amina Hodžić',
                'date_of_birth' => '1990-05-14',
                'national_id' => $nationalId,
                'contact' => '+387 61 111 222',
                'local_record_number' => 'REC-'.Str::random(6),
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $identity = PatientIdentity::query()
            ->where('national_id_hash', EncryptedBinary::deterministicHash($nationalId))
            ->first();

        $this->assertNotNull($identity, 'PatientRegistrar::register() mora kreirati globalni PatientIdentity.');
        $this->assertSame('Amina Hodžić', EncryptedBinary::decrypt($identity->legal_name_enc));
        $this->assertSame('+387 61 111 222', EncryptedBinary::decrypt($identity->contact_enc));

        $record = app(TenantContext::class)->runFor(
            $organization->id,
            fn (): ?OrganizationPatientRecord => OrganizationPatientRecord::query()
                ->where('organization_id', $organization->id)
                ->where('patient_identity_id', $identity->id)
                ->first(),
        );

        $this->assertNotNull($record, 'PatientRegistrar::register() mora kreirati OrganizationPatientRecord povezan sa istim PatientIdentity.');
        $this->assertSame('active', $record->status);
    }

    public function test_alerts_summary_displays_when_non_empty(): void
    {
        [$organization, $user] = $this->makeOwnerAdmin();

        $record = $this->createRecordFor($organization, [
            [
                'type' => 'allergy',
                'text' => 'Alergija na penicilin',
                'criticality' => 'high',
                'critical' => true,
                'recorded_at' => now()->toIso8601String(),
            ],
        ]);

        $this->actingAs($user);
        app(TenantContext::class)->set($organization->id);
        app(CurrentUserContext::class)->set($user->id);

        Livewire::test(ViewOrganizationPatientRecord::class, ['record' => $record->getRouteKey()])
            ->assertSee('Alergija na penicilin');
    }

    /**
     * Opt-in link akcija (`optInLink` u OrganizationPatientRecordsTable) — bez nje je jedini put
     * do Telegram/Viber opt-ina `php artisan notifications:opt-in-link`, sto osoblje ordinacije
     * ne koristi, pa bi ta dva kanala bila mrtva u praksi.
     *
     * Dokazuje da akcija stvarno IZDA token (red u `channel_opt_in_tokens` za tog pacijenta) i da
     * se u bazi cuva iskljucivo hash — plaintext token postoji samo u linku koji vidi osoblje.
     */
    public function test_opt_in_link_action_issues_token_for_the_patient(): void
    {
        config()->set('notifications.channels.telegram.bot_username', 'dentalhub_bot');

        [$organization, $user] = $this->makeOwnerAdmin();
        $record = $this->createRecordFor($organization);

        $this->actingAs($user);
        app(TenantContext::class)->set($organization->id);
        app(CurrentUserContext::class)->set($user->id);

        $this->assertSame(0, ChannelOptInToken::query()->where('patient_identity_id', $record->patient_identity_id)->count());

        Livewire::test(ListOrganizationPatientRecords::class)
            ->callTableAction('optInLink', $record)
            ->assertNotified('Link izdat — pošaljite ga pacijentu');

        /** @var ChannelOptInToken $token */
        $token = ChannelOptInToken::query()->where('patient_identity_id', $record->patient_identity_id)->sole();

        $this->assertNull($token->used_at, 'Novoizdat token ne smije biti oznacen kao iskoristen.');
        $this->assertTrue($token->expires_at->isFuture(), 'Token mora imati buduci rok isteka.');
        // U bazi je HMAC hash, nikad plaintext — procureni red ne smije biti upotrebljiv link.
        $this->assertNotSame('', $token->token_hash);
        $this->assertSame(64, strlen($token->token_hash), 'token_hash mora biti sha256 hex (64 znaka).');
    }

    /**
     * `PracticeRelationship` (status active) je namjerno kreirana ovdje — App\Support\Authorization
     * \AccessEvaluator::evaluateCareRelationship() zahtijeva SOPSTVENI odnos ordinacije sa
     * pacijentom (ili aktivan ConsentGrant) prije nego dozvoli `view`/`update` bilo kojeg
     * pacijent-scoped resursa (Ustav §3 formula tenant_membership ∧ role_permission ∧
     * care_relationship ∧ purpose ∧ record_scope, docs/security/SECURITY-PRIVACY.md). Sam
     * PatientRegistrar::register() namjerno NE kreira taj odnos (van dosega T201) — isti obrazac
     * fixture-a kao tests/Feature/Authorization/Support/TenantOwnedRowFactory.
     *
     * @param  list<array<string, mixed>>  $alertsSummary
     */
    private function createRecordFor(Organization $organization, array $alertsSummary = []): OrganizationPatientRecord
    {
        return app(TenantContext::class)->runFor(
            $organization->id,
            function () use ($organization, $alertsSummary): OrganizationPatientRecord {
                $identity = PatientIdentity::create([
                    'legal_name_enc' => EncryptedBinary::encrypt('Pacijent '.Str::random(6)),
                ]);

                PracticeRelationship::create([
                    'organization_id' => $organization->id,
                    'patient_identity_id' => $identity->id,
                    'status' => 'active',
                ]);

                return OrganizationPatientRecord::create([
                    'organization_id' => $organization->id,
                    'patient_identity_id' => $identity->id,
                    'local_record_number' => 'REC-'.Str::random(6),
                    'status' => 'active',
                    'alerts_summary' => $alertsSummary,
                ]);
            },
        );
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
}
