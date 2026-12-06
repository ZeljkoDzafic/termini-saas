<?php

declare(strict_types=1);

namespace Tests\Feature\Authentication;

use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\User;
use Filament\Panel;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * T401 (osoblje/platform admin dio — pacijentski OTP portal ostaje poseban task): dokazuje da
 * `App\Models\User` stvarno radi kao Laravel Authenticatable (kolona `password_hash`, ne
 * `password`; bez `remember_token`), i da prijava bira aktivnu organizaciju u sesiju za
 * `TenantResolver` (App\Listeners\SelectActiveOrganizationOnLogin).
 */
final class StaffLoginTest extends TestCase
{
    use DatabaseTransactions;

    public function test_user_can_authenticate_with_correct_password(): void
    {
        $user = User::create([
            'email' => 'staff@ordinacija.test',
            'password_hash' => Hash::make('ispravna-lozinka'),
            'locale' => 'bs',
        ]);

        $this->assertTrue(Auth::guard('web')->attempt([
            'email' => 'staff@ordinacija.test',
            'password' => 'ispravna-lozinka',
        ]));

        $this->assertTrue(Auth::guard('web')->check());
        $this->assertSame($user->id, Auth::guard('web')->id());
    }

    public function test_wrong_password_does_not_authenticate(): void
    {
        User::create([
            'email' => 'staff2@ordinacija.test',
            'password_hash' => Hash::make('ispravna-lozinka'),
            'locale' => 'bs',
        ]);

        $this->assertFalse(Auth::guard('web')->attempt([
            'email' => 'staff2@ordinacija.test',
            'password' => 'pogresna-lozinka',
        ]));

        $this->assertFalse(Auth::guard('web')->check());
    }

    public function test_password_hash_is_never_serialized_to_array_or_json(): void
    {
        $user = User::create([
            'email' => 'hidden@ordinacija.test',
            'password_hash' => Hash::make('bilo-sta'),
            'locale' => 'bs',
        ]);

        $this->assertArrayNotHasKey('password_hash', $user->toArray());
    }

    public function test_login_selects_first_active_membership_as_active_organization(): void
    {
        $user = User::create([
            'email' => 'multi@ordinacija.test',
            'password_hash' => Hash::make('lozinka'),
            'locale' => 'bs',
        ]);

        $laterOrganization = $this->makeOrganization('Kasnija ordinacija');
        $earlierOrganization = $this->makeOrganization('Ranija ordinacija');

        OrganizationMembership::create([
            'organization_id' => $laterOrganization->id,
            'user_id' => $user->id,
            'role' => 'dentist',
            'permissions' => [],
            'active_from' => '2026-06-01',
        ]);
        OrganizationMembership::create([
            'organization_id' => $earlierOrganization->id,
            'user_id' => $user->id,
            'role' => 'dentist',
            'permissions' => [],
            'active_from' => '2026-01-01',
        ]);

        Auth::guard('web')->login($user);

        $this->assertSame($earlierOrganization->id, session('active_organization_id'));
    }

    public function test_login_does_not_select_membership_that_has_not_started_yet(): void
    {
        $user = User::create([
            'email' => 'future@ordinacija.test',
            'password_hash' => Hash::make('lozinka'),
            'locale' => 'bs',
        ]);

        $futureOrganization = $this->makeOrganization('Buduca ordinacija');

        OrganizationMembership::create([
            'organization_id' => $futureOrganization->id,
            'user_id' => $user->id,
            'role' => 'dentist',
            'permissions' => [],
            'active_from' => '2099-01-01',
        ]);

        Auth::guard('web')->login($user);

        $this->assertNull(session('active_organization_id'));
    }

    /**
     * Filament\Models\Contracts\FilamentUser: bez ovoga SVAKI autentikovan korisnik smije u
     * panel cim APP_ENV nije 'local' (vidi napomenu direktno u interfejsu) — ovo je bio pravi
     * produkcijski blocker koji je jedan od paralelnih agenata otkrio dok je gradio
     * PracticeLocationResourceTest (morao je zaobici Authenticate middleware da bi uopste
     * testirao resurs). Ovaj test dokazuje da je App\Models\User::canAccessPanel() stvarno
     * ispravan, ne samo da postoji.
     */
    public function test_user_with_active_membership_can_access_practice_panel(): void
    {
        $user = User::create([
            'email' => 'ima-clanstvo@ordinacija.test',
            'password_hash' => Hash::make('lozinka'),
            'locale' => 'bs',
        ]);
        $organization = $this->makeOrganization('Ordinacija sa clanstvom');
        OrganizationMembership::create([
            'organization_id' => $organization->id,
            'user_id' => $user->id,
            'role' => 'dentist',
            'permissions' => [],
            'active_from' => '2026-01-01',
        ]);

        $panel = filament()->getPanel('practice');
        $this->assertNotNull($panel);

        $this->assertTrue($user->canAccessPanel($panel));
    }

    public function test_user_without_any_membership_cannot_access_practice_panel(): void
    {
        $user = User::create([
            'email' => 'bez-clanstva@ordinacija.test',
            'password_hash' => Hash::make('lozinka'),
            'locale' => 'bs',
        ]);

        $panel = filament()->getPanel('practice');
        $this->assertNotNull($panel);

        $this->assertFalse($user->canAccessPanel($panel));
    }

    public function test_user_with_only_expired_membership_cannot_access_practice_panel(): void
    {
        $user = User::create([
            'email' => 'isteklo-clanstvo@ordinacija.test',
            'password_hash' => Hash::make('lozinka'),
            'locale' => 'bs',
        ]);
        $organization = $this->makeOrganization('Ordinacija sa isteklim clanstvom');
        OrganizationMembership::create([
            'organization_id' => $organization->id,
            'user_id' => $user->id,
            'role' => 'dentist',
            'permissions' => [],
            'active_from' => '2020-01-01',
            'active_until' => '2020-12-31',
        ]);

        $panel = filament()->getPanel('practice');
        $this->assertNotNull($panel);

        $this->assertFalse($user->canAccessPanel($panel));
    }

    public function test_can_access_panel_denies_unknown_panel_id_by_default(): void
    {
        $user = User::create([
            'email' => 'nepoznat-panel@ordinacija.test',
            'password_hash' => Hash::make('lozinka'),
            'locale' => 'bs',
        ]);
        $organization = $this->makeOrganization('Ordinacija');
        OrganizationMembership::create([
            'organization_id' => $organization->id,
            'user_id' => $user->id,
            'role' => 'dentist',
            'permissions' => [],
            'active_from' => '2026-01-01',
        ]);

        /** @var Panel $unknownPanel */
        $unknownPanel = Panel::make()->id('some-other-panel');

        $this->assertFalse($user->canAccessPanel($unknownPanel));
    }

    /**
     * Regresija: `User::create()` bez eksplicitnog `is_platform_admin` ostavlja atribut `null` u
     * memoriji (DB default `false` se ne materijalizuje bez SELECT-a) — `canAccessPanel()` MORA
     * ovo tretirati kao "nije platform admin", ne baciti TypeError (deklarisan povratni tip je
     * `bool`, ne `bool|null`).
     */
    public function test_user_created_without_explicit_platform_admin_flag_cannot_access_platform_panel(): void
    {
        $user = User::create([
            'email' => 'default-flag@ordinacija.test',
            'password_hash' => Hash::make('lozinka'),
            'locale' => 'bs',
        ]);

        $panel = filament()->getPanel('platform');
        $this->assertNotNull($panel);

        $this->assertFalse($user->canAccessPanel($panel));
    }

    private function makeOrganization(string $name): Organization
    {
        return Organization::create([
            'legal_name' => $name.' d.o.o.',
            'public_name' => $name,
            'country_code' => 'BA',
        ]);
    }
}
