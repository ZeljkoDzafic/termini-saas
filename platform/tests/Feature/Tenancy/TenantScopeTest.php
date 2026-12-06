<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use App\Models\Location;
use App\Models\Organization;
use App\Support\Tenancy\MissingTenantContextException;
use App\Support\Tenancy\SetsPostgresTenantVariable;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Ustav §3 / AGENTS.md pravilo #2: svaki tenant-scoped upit mora imati organization_id.
 * Ovi testovi dokazuju da tenant A ne moze citati podatke tenanta B kroz Eloquent scope
 * (BelongsToTenant), i da propust da se postavi TenantContext puca glasno umjesto da tiho
 * vrati sve redove.
 */
final class TenantScopeTest extends TestCase
{
    use DatabaseTransactions;

    public function test_query_without_tenant_context_throws(): void
    {
        $organization = $this->makeOrganization();
        Location::create(['organization_id' => $organization->id, 'name' => 'Ordinacija A']);

        app(TenantContext::class)->forget();

        $this->expectException(MissingTenantContextException::class);

        Location::query()->get();
    }

    public function test_tenant_a_cannot_see_tenant_b_rows(): void
    {
        $organizationA = $this->makeOrganization();
        $organizationB = $this->makeOrganization();

        $locationA = Location::create(['organization_id' => $organizationA->id, 'name' => 'Lokacija A']);
        $locationB = Location::create(['organization_id' => $organizationB->id, 'name' => 'Lokacija B']);

        app(TenantContext::class)->set($organizationA->id);
        $visibleIds = Location::query()->pluck('id');

        $this->assertTrue($visibleIds->contains($locationA->id));
        $this->assertFalse($visibleIds->contains($locationB->id));

        app(TenantContext::class)->set($organizationB->id);
        $visibleIds = Location::query()->pluck('id');

        $this->assertTrue($visibleIds->contains($locationB->id));
        $this->assertFalse($visibleIds->contains($locationA->id));
    }

    public function test_without_tenant_scope_sees_both_tenants(): void
    {
        $organizationA = $this->makeOrganization();
        $organizationB = $this->makeOrganization();

        $locationA = Location::create(['organization_id' => $organizationA->id, 'name' => 'Lokacija A']);
        $locationB = Location::create(['organization_id' => $organizationB->id, 'name' => 'Lokacija B']);

        app(TenantContext::class)->forget();
        $allIds = Location::withoutTenantScope()->pluck('id');

        $this->assertTrue($allIds->contains($locationA->id));
        $this->assertTrue($allIds->contains($locationB->id));
    }

    public function test_runfor_restores_previous_context_after_callback(): void
    {
        $organizationA = $this->makeOrganization();
        $organizationB = $this->makeOrganization();

        $context = app(TenantContext::class);
        $context->set($organizationA->id);

        $seenInsideCallback = $context->runFor($organizationB->id, static fn (): ?string => $context->id());

        $this->assertSame($organizationB->id, $seenInsideCallback);
        $this->assertSame($organizationA->id, $context->id());
    }

    /**
     * Bonus dokaz da SetsPostgresTenantVariable stvarno postavlja PostgreSQL sesijsku
     * promjenljivu koju RLS politike citaju (migracija 0001_01_01_000013) — Eloquent scope
     * je pomoc za ergonomiju, RLS je stvarna linija odbrane (ADR-0007).
     */
    public function test_sets_postgres_tenant_variable_writes_session_setting(): void
    {
        $organization = $this->makeOrganization();

        DB::transaction(function () use ($organization): void {
            (new SetsPostgresTenantVariable)->set($organization->id);

            $row = (array) DB::selectOne("SELECT current_setting('dentalhub.organization_id', true) AS value");

            $this->assertSame($organization->id, $row['value']);
        });
    }

    private function makeOrganization(): Organization
    {
        return Organization::create([
            'legal_name' => 'Ordinacija d.o.o.',
            'public_name' => 'Ordinacija',
            'country_code' => 'BA',
        ]);
    }
}
