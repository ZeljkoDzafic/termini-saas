<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\User;
use App\Support\Authorization\Role;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * tasks.md T005 — Platform panel (organizacije). Za razliku od
 * Tests\Feature\Filament\PracticeLocationResourceTest, ovo IDE kroz pravi HTTP zahtjev
 * (Filament\Http\Middleware\Authenticate + User::canAccessPanel()), jer platform panel nema
 * "tenant"/"tenant.required" middleware koji bi zahtijevao ručno primljen TenantContext — jedina
 * prepreka (User ne implementira FilamentUser) je već riješena (StaffLoginTest).
 */
final class PlatformOrganizationResourceTest extends TestCase
{
    use DatabaseTransactions;

    public function test_platform_admin_can_access_organizations_list(): void
    {
        $admin = $this->makePlatformAdmin();

        $response = $this->actingAs($admin)->get('/platform/organizations');

        $response->assertOk();
    }

    public function test_regular_staff_without_platform_admin_flag_is_denied_the_platform_panel(): void
    {
        $organization = Organization::create([
            'legal_name' => 'Obicna ordinacija d.o.o.',
            'public_name' => 'Obicna ordinacija',
            'country_code' => 'BA',
        ]);
        $staff = User::create([
            'email' => 'staff-'.Str::random(8).'@example.test',
            'password_hash' => Hash::make('lozinka'),
            'locale' => 'bs',
            'is_platform_admin' => false,
        ]);
        OrganizationMembership::create([
            'organization_id' => $organization->id,
            'user_id' => $staff->id,
            'role' => Role::OwnerAdmin->value,
            'active_from' => now()->subDay()->toDateString(),
        ]);

        $response = $this->actingAs($staff)->get('/platform/organizations');

        $response->assertForbidden();
    }

    public function test_unauthenticated_visitor_is_redirected_to_platform_login(): void
    {
        $response = $this->get('/platform/organizations');

        $response->assertRedirect('/platform/login');
    }

    public function test_organization_policy_denies_non_admin_at_the_gate_level(): void
    {
        $staff = User::create([
            'email' => 'gate-'.Str::random(8).'@example.test',
            'password_hash' => Hash::make('lozinka'),
            'locale' => 'bs',
            'is_platform_admin' => false,
        ]);
        $admin = $this->makePlatformAdmin();

        $organization = Organization::create([
            'legal_name' => 'Test ordinacija d.o.o.',
            'public_name' => 'Test ordinacija',
            'country_code' => 'BA',
        ]);

        $this->assertFalse($staff->can('update', $organization));
        $this->assertTrue($admin->can('update', $organization));
    }

    private function makePlatformAdmin(): User
    {
        return User::create([
            'email' => 'admin-'.Str::random(8).'@example.test',
            'password_hash' => Hash::make('lozinka'),
            'locale' => 'bs',
            'is_platform_admin' => true,
        ]);
    }
}
