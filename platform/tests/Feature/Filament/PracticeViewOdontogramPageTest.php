<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Domain\Clinical\Odontogram\FdiToothCode;
use App\Domain\Clinical\Odontogram\ToothEventRecorder;
use App\Domain\Clinical\Odontogram\ToothEventStatus;
use App\Domain\Clinical\Odontogram\ToothEventType;
use App\Domain\Clinical\Odontogram\ToothScope;
use App\Domain\Identity\CurrentUserContext;
use App\Filament\Practice\Resources\OrganizationPatientRecords\Pages\ViewOdontogram;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\OrganizationPatientRecord;
use App\Models\PatientIdentity;
use App\Models\PracticeRelationship;
use App\Models\Provider;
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
 * T205 (prikazni sloj) — App\Filament\Practice\Resources\OrganizationPatientRecords
 * \Pages\ViewOdontogram, stranica koja veze vec testiran OdontogramProjector/OdontogramSnapshot
 * (tests/Feature/Clinical/OdontogramTest.php) za SVG prikaz jednog pacijenta unutar Practice
 * panela. Isti obrazac kao PracticeOrganizationPatientRecordResourceTest: Livewire::test() ne
 * prolazi kroz HTTP kernel, pa se tenant/auth kontekst postavlja rucno.
 *
 * Dokazuje:
 *   (a) stranica se renderuje i SVG sadrzi tacno 32 zuba (stalna denticija, podrazumijevano)
 *       za pacijenta iz sopstvene organizacije;
 *   (b) korisnik iz DRUGE organizacije ne moze otvoriti tudji karton — OrganizationPatientRecord
 *       ::BelongsToTenant global scope (TenantContext=organizacija B) sakriva tudji red PRIJE
 *       nego Policy uopste dodje na red, pa resolveRecordRouteBinding() vraca null -> 404;
 *   (c) "prikaz na dan" (asOf) stvarno mijenja koji su dogadjaji vidljivi — zub sa effective_at
 *       NAKON odabranog datuma nestaje iz projekcije (kategorija pada na "none").
 */
final class PracticeViewOdontogramPageTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('practice'));
    }

    public function test_renders_svg_with_one_element_per_permanent_tooth(): void
    {
        [$organization, $user, $record] = $this->makeOwnerAdminWithRecord();

        $this->actingAs($user);
        app(TenantContext::class)->set($organization->id);
        app(CurrentUserContext::class)->set($user->id);

        $component = Livewire::test(ViewOdontogram::class, ['record' => $record->getRouteKey()]);
        $component->assertSuccessful();
        $html = $component->html();

        $this->assertSame(32, substr_count($html, 'data-tooth="'));
    }

    public function test_cross_tenant_user_is_denied_access(): void
    {
        [, , $recordA] = $this->makeOwnerAdminWithRecord();
        [$organizationB, $userB] = $this->makeOwnerAdmin();

        $this->actingAs($userB);
        app(TenantContext::class)->set($organizationB->id);
        app(CurrentUserContext::class)->set($userB->id);

        // BelongsToTenant global scope (TenantContext=organizationB) filtrira tudji red PRIJE
        // nego Policy uopste dodje na red -> resolveRecordRouteBinding() vraca null -> 404, ne
        // 403 (provjereno instrumentacijom u razvoju ovog testa) — dvostruka odbrana iz
        // ViewOdontogram dockblocka, ne zamjena jedno za drugo.
        Livewire::test(ViewOdontogram::class, ['record' => $recordA->getRouteKey()])
            ->assertNotFound();
    }

    public function test_as_of_date_picker_filters_events_by_effective_date(): void
    {
        [$organization, $user, $record, $provider] = $this->makeOwnerAdminWithRecord();

        app(TenantContext::class)->set($organization->id);

        $recorder = new ToothEventRecorder;

        $recorder->record(
            organizationId: $organization->id,
            patientIdentityId: $record->patient_identity_id,
            authorProviderId: $provider->id,
            scope: ToothScope::tooth(FdiToothCode::fromString('17')),
            eventType: ToothEventType::Material,
            status: ToothEventStatus::Observed,
            effectiveAt: CarbonImmutable::parse('2026-01-10 09:00:00', 'UTC'),
        );

        $recorder->record(
            organizationId: $organization->id,
            patientIdentityId: $record->patient_identity_id,
            authorProviderId: $provider->id,
            scope: ToothScope::tooth(FdiToothCode::fromString('26')),
            eventType: ToothEventType::Material,
            status: ToothEventStatus::Observed,
            effectiveAt: CarbonImmutable::parse('2026-03-10 09:00:00', 'UTC'),
        );

        $this->actingAs($user);
        app(CurrentUserContext::class)->set($user->id);

        $component = Livewire::test(ViewOdontogram::class, ['record' => $record->getRouteKey()]);
        $component->assertSuccessful();

        $currentHtml = $component->html();
        $this->assertStringContainsString('data-tooth="17" data-category="existing"', $currentHtml);
        $this->assertStringContainsString('data-tooth="26" data-category="existing"', $currentHtml);

        $component->set('asOf', '2026-02-01');
        $historicalHtml = $component->html();
        $this->assertStringContainsString('data-tooth="17" data-category="existing"', $historicalHtml);
        $this->assertStringContainsString('data-tooth="26" data-category="none"', $historicalHtml);
    }

    /**
     * @return array{0: Organization, 1: User, 2: OrganizationPatientRecord, 3: Provider}
     */
    private function makeOwnerAdminWithRecord(): array
    {
        [$organization, $user] = $this->makeOwnerAdmin();

        [$record, $provider] = app(TenantContext::class)->runFor(
            $organization->id,
            function () use ($organization): array {
                $identity = PatientIdentity::create([]);

                $record = OrganizationPatientRecord::create([
                    'organization_id' => $organization->id,
                    'patient_identity_id' => $identity->id,
                    'local_record_number' => 'REC-'.Str::random(6),
                    'status' => 'active',
                    'alerts_summary' => [],
                ]);

                // App\Support\Authorization\AccessEvaluator::evaluateCareRelationship() zahtijeva
                // SOPSTVENI odnos ordinacije sa pacijentom (ili aktivan ConsentGrant) prije nego
                // dozvoli view/update patient-scoped resursa (Ustav §3 formula) — isti obrazac
                // fixture-a kao PracticeOrganizationPatientRecordResourceTest::createRecordFor().
                PracticeRelationship::create([
                    'organization_id' => $organization->id,
                    'patient_identity_id' => $identity->id,
                    'status' => 'active',
                ]);

                $provider = Provider::create([
                    'display_name' => 'Dr. Test',
                ]);

                return [$record, $provider];
            },
        );

        return [$organization, $user, $record, $provider];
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
