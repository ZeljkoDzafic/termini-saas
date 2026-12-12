<?php

declare(strict_types=1);

namespace Tests\Feature\Authorization;

use App\Models\Location;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\OrganizationPatientRecord;
use App\Models\User;
use App\Support\Tenancy\BelongsToTenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Authorization\Support\InteractsWithTenantHttp;
use Tests\Feature\Authorization\Support\TenantOwnedRowFactory;
use Tests\TestCase;

/**
 * OBAVEZNI GATE (docs/TESTING.md § "Tenant izolacija — obavezni gate", Ustav §3,
 * ROADMAP.md KPI "cross-tenant access violations = 0"). Dokazuje da tenant A ne moze citati
 * podatke tenanta B:
 *
 *   1. kroz Eloquent, za SVAKI model sa BelongsToTenant traitom (refleksija, ne rucna lista —
 *      vidi tenantOwnedModelProvider);
 *   2. kroz HTTP sloj (privremena test ruta ovdje, ne trajna aplikaciona ruta);
 *   3. da withoutTenantScope() escape hatch stvarno radi (namjerno, za platformski panel);
 *   4. da korisnik bez aktivnog clanstva dobija 403.
 *
 * RLS provjera BEZ Eloquent global scope-a (raw SQL, sa/bez postavljene sesijske promjenljive)
 * je namjerno u ODVOJENOM fajlu (TenantIsolationRlsTest) koji NE koristi DatabaseTransactions —
 * vidi komentar tamo za razlog (SET LOCAL/SAVEPOINT interakcija).
 */
final class TenantIsolationTest extends TestCase
{
    use DatabaseTransactions;
    use InteractsWithTenantHttp;

    /**
     * PHPUnit sakuplja data providere prije nego TestCase::setUp() boot-uje aplikaciju (isti
     * razlog kao tests/Feature/Models/SchemaIntegrityTest::modelClassProvider) — putanja se
     * racuna direktno preko __DIR__, ne app_path().
     *
     * @return list<array{0: class-string<Model>}>
     */
    public static function tenantOwnedModelProvider(): array
    {
        $modelsPath = dirname(__DIR__, 3).'/app/Models';
        $classes = [];

        foreach (glob($modelsPath.'/*.php') ?: [] as $file) {
            $class = 'App\\Models\\'.basename($file, '.php');

            if (is_subclass_of($class, Model::class)
                && in_array(BelongsToTenant::class, class_uses_recursive($class), true)) {
                $classes[] = [$class];
            }
        }

        sort($classes);

        return $classes;
    }

    /**
     * @param  class-string<Model>  $modelClass
     */
    #[DataProvider('tenantOwnedModelProvider')]
    public function test_tenant_a_cannot_read_tenant_b_rows_through_eloquent(string $modelClass): void
    {
        $organizationA = $this->makeOrganization();
        $organizationB = $this->makeOrganization();

        $factory = new TenantOwnedRowFactory;
        $rowA = $factory->create($modelClass, $organizationA->id);
        $rowB = $factory->create($modelClass, $organizationB->id);

        app(TenantContext::class)->set($organizationA->id);
        $visibleFromA = $modelClass::query()->pluck((new $modelClass)->getKeyName());

        // $rowA/$rowB su tipizirani kao bazni Model (factory->create() vraca dinamicki
        // $modelClass), pa PHPStan ne poznaje ->id; getKey() je isti primarni kljuc za sve
        // BelongsToTenant modele ovdje; TableSetting (location_id) i TableReservation (appointment_id) imaju 1:1 primarni kljuc, pa se ime kljuca cita iz modela.
        $this->assertTrue(
            $visibleFromA->contains($rowA->getKey()),
            sprintf('%s: sopstveni red mora biti vidljiv pod tenant kontekstom A.', $modelClass)
        );
        $this->assertFalse(
            $visibleFromA->contains($rowB->getKey()),
            sprintf('%s: red organizacije B je procurio pod tenant kontekstom A — Ustav §3 povreda.', $modelClass)
        );

        app(TenantContext::class)->set($organizationB->id);
        $visibleFromB = $modelClass::query()->pluck((new $modelClass)->getKeyName());

        $this->assertTrue(
            $visibleFromB->contains($rowB->getKey()),
            sprintf('%s: sopstveni red mora biti vidljiv pod tenant kontekstom B.', $modelClass)
        );
        $this->assertFalse(
            $visibleFromB->contains($rowA->getKey()),
            sprintf('%s: red organizacije A je procurio pod tenant kontekstom B — Ustav §3 povreda.', $modelClass)
        );
    }

    /**
     * Isti dokaz kao gore, ali kroz HTTP sloj: privremena ruta registrovana SAMO za trajanje
     * ovog testa (docs/TESTING.md zahtijeva bas ovo — "kroz HTTP, ne samo unit test"). Ruta nije
     * dio aplikacije (routes/web.php) jer je cisto test-only escajlds; middleware lanac
     * ("tenant","tenant.required") je identican onome koji bi stvarna ordinacijska ruta koristila.
     */
    public function test_http_layer_blocks_cross_tenant_access_via_route_parameter(): void
    {
        $memberA = $this->makeActiveMember();
        $memberB = $this->makeActiveMember();

        $factory = new TenantOwnedRowFactory;
        $locationA = $factory->create(Location::class, $memberA['organization']->id);
        $locationB = $factory->create(Location::class, $memberB['organization']->id);
        // TenantOwnedRowFactory::create() vraca generican Model (radi za bilo koji $modelClass) —
        // ovdje je poznato da je konkretan tip uvijek Location (proslijedjen Location::class), pa
        // se to potvrdjuje za PHPStan umjesto zaobilaznog getKey()/cast-a.
        assert($locationA instanceof Location);
        assert($locationB instanceof Location);

        // Napomena: Route::middleware([...])->get(...) (staticki, RouteRegistrar) NE prihvata
        // Closure u nizu (pokusava ga pretvoriti u string za grupisanje ruta) — zato se ovdje prvo
        // registruje ruta (Route::get vraca konkretan Route objekat), pa se middleware dodaje
        // fluentno preko njegove instancne metode, koju Illuminate\Pipeline podrzava za Closure.
        Route::get('/__test/tenant-isolation/locations/{id}', function (string $id) {
            $location = Location::query()->find($id);

            return $location === null
                ? response()->json(['found' => false], 404)
                : response()->json(['found' => true, 'id' => $location->id]);
        })->middleware([$this->authStubMiddleware(), 'tenant', 'tenant.required']);

        // Org A cita sopstvenu lokaciju bez problema.
        $this->withHeaders($this->tenantHeaders($memberA['organization']->id, $memberA['user']->id))
            ->getJson('/__test/tenant-isolation/locations/'.$locationA->id)
            ->assertOk()
            ->assertJson(['found' => true, 'id' => $locationA->id]);

        // Org A NE MOZE dobiti lokaciju org B kroz isti endpoint — 404 (Eloquent global scope je
        // "sakrio" red), NIKAD 200 sa tudjim podatkom.
        $this->withHeaders($this->tenantHeaders($memberA['organization']->id, $memberA['user']->id))
            ->getJson('/__test/tenant-isolation/locations/'.$locationB->id)
            ->assertNotFound();
    }

    /**
     * ADR-0007/BelongsToTenant: withoutTenantScope() je namjerni escape hatch za platformski
     * panel (van tenant konteksta), ne bag — mora raditi kad se eksplicitno pozove.
     */
    public function test_without_tenant_scope_sees_both_tenants(): void
    {
        $organizationA = $this->makeOrganization();
        $organizationB = $this->makeOrganization();

        $factory = new TenantOwnedRowFactory;
        $rowA = $factory->create(OrganizationPatientRecord::class, $organizationA->id);
        $rowB = $factory->create(OrganizationPatientRecord::class, $organizationB->id);

        $ids = OrganizationPatientRecord::withoutTenantScope()->pluck('id');

        $this->assertTrue($ids->contains($rowA->getKey()));
        $this->assertTrue($ids->contains($rowB->getKey()));
    }

    /**
     * Ustav §3 / ResolveTenant middleware: clanstvo sa active_until u proslosti se ne racuna kao
     * aktivno (TenantMembershipChecker::activeRoles) — zahtjev mora dobiti 403, ne tihi prolaz.
     */
    public function test_user_without_active_membership_gets_403(): void
    {
        $organization = $this->makeOrganization();
        $user = User::create(['email' => 'inactive-'.uniqid().'@example.test']);

        OrganizationMembership::create([
            'organization_id' => $organization->id,
            'user_id' => $user->id,
            'role' => 'owner_admin',
            'active_from' => now()->subDays(60)->toDateString(),
            // Isteklo juce — clanstvo vise nije aktivno.
            'active_until' => now()->subDay()->toDateString(),
        ]);

        Route::get('/__test/tenant-isolation/whoami', fn () => response()->json(['ok' => true]))
            ->middleware([$this->authStubMiddleware(), 'tenant']);

        $this->withHeaders($this->tenantHeaders($organization->id, $user->id))
            ->getJson('/__test/tenant-isolation/whoami')
            ->assertForbidden();
    }

    private function makeOrganization(): Organization
    {
        return Organization::create([
            'legal_name' => 'Ordinacija d.o.o. '.uniqid(),
            'public_name' => 'Ordinacija',
            'country_code' => 'BA',
        ]);
    }

    /**
     * @return array{organization: Organization, user: User, membership: OrganizationMembership}
     */
    private function makeActiveMember(string $role = 'owner_admin'): array
    {
        $organization = $this->makeOrganization();
        $user = User::create(['email' => 'member-'.uniqid().'@example.test']);

        $membership = OrganizationMembership::create([
            'organization_id' => $organization->id,
            'user_id' => $user->id,
            'role' => $role,
            'active_from' => now()->subDay()->toDateString(),
            'active_until' => null,
        ]);

        return ['organization' => $organization, 'user' => $user, 'membership' => $membership];
    }
}
