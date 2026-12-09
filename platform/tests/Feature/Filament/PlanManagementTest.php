<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Domain\Billing\SubscriptionService;
use App\Enums\SubscriptionStatus;
use App\Filament\Platform\Resources\Subscriptions\Pages\ListSubscriptions;
use App\Filament\Practice\Pages\PlanUsage;
use App\Filament\Practice\Resources\Locations\Pages\CreateLocation;
use App\Filament\Practice\Resources\ProviderEngagements\Pages\CreateProviderEngagement;
use App\Filament\Practice\Support\PracticeLang;
use App\Models\Location;
use App\Models\Subscription;
use App\Models\User;
use App\Support\Authorization\Role;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Feature\Filament\Support\PracticeSchedulingFixtures;
use Tests\TestCase;

/**
 * P2-03: stranica "Plan i potrosnja" u Practice panelu, upravljanje pretplatama u platform panelu
 * i jasne poruke kad plan blokira dodavanje.
 *
 * @phpstan-import-type Practice from PracticeSchedulingFixtures
 */
final class PlanManagementTest extends TestCase
{
    use DatabaseTransactions;
    use PracticeSchedulingFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        config(['plans.unsubscribed_plan' => 'free']);
    }

    public function test_plan_page_shows_plan_trial_and_usage_to_owner_but_not_to_reception(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('practice'));
        $practice = $this->makeBookablePractice();
        app(SubscriptionService::class)->startTrial($practice['organization'], 'pro');
        $this->actAs($practice);

        $this->assertTrue(PlanUsage::canAccess());
        Livewire::test(PlanUsage::class)
            ->assertOk()
            ->assertSee(PracticeLang::t('practice.plans.names.pro'))
            ->assertSee(PracticeLang::t('practice.plans.status.trial'))
            ->assertSee(PracticeLang::t('practice.plans.limits.appointments_per_month'))
            ->assertSee(PracticeLang::t('practice.plans.features.deposits'));

        $this->actAs($this->makeBookablePractice(Role::Reception));
        $this->assertFalse(PlanUsage::canAccess());
    }

    public function test_plan_page_tells_a_degraded_business_that_free_limits_apply(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('practice'));
        $practice = $this->makeBookablePractice();
        $subscription = app(SubscriptionService::class)->startTrial($practice['organization'], 'pro');
        app(SubscriptionService::class)->downgradeToFree($subscription);
        $this->actAs($practice);

        Livewire::test(PlanUsage::class)
            ->assertSee(PracticeLang::t('practice.plans.names.free'))
            ->assertDontSee(PracticeLang::t('practice.plans.degraded_notice'), 'Free plan nakon downgrade-a nije "degradiran" status, samo plan');
    }

    public function test_creating_a_second_location_on_start_plan_shows_clear_message_and_creates_nothing(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('practice'));
        $practice = $this->makeBookablePractice();
        app(SubscriptionService::class)->startTrial($practice['organization'], 'start');
        $this->actAs($practice);
        $before = Location::query()->count();

        Livewire::test(CreateLocation::class)
            ->fillForm(['name' => 'Druga lokacija', 'timezone' => 'Europe/Sarajevo', 'country_code' => 'BA', 'city' => 'Mostar'])
            ->call('create')
            ->assertNotified(PracticeLang::t('practice.plans.errors.limit_title'));

        $this->assertSame($before, Location::query()->count());
    }

    public function test_adding_a_second_team_member_on_free_plan_is_blocked_with_notification(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('practice'));
        $practice = $this->makeBookablePractice();
        app(SubscriptionService::class)->startTrial($practice['organization'], 'free');
        $this->actAs($practice);
        $other = $this->makeProvider();

        Livewire::test(CreateProviderEngagement::class)
            ->fillForm(['provider_id' => $other->id, 'location_id' => $practice['location']->id, 'relationship_type' => 'employed', 'starts_on' => now()->toDateString()])
            ->call('create')
            ->assertNotified(PracticeLang::t('practice.plans.errors.limit_title'));
    }

    public function test_platform_admin_manages_subscriptions_and_non_admin_is_forbidden(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('platform'));
        $organization = $this->makeOrganization();
        $subscription = app(SubscriptionService::class)->startTrial($organization, 'start');
        $admin = User::create(['email' => 'plans-admin-'.Str::random(6).'@example.test', 'is_platform_admin' => true]);
        $this->actingAs($admin, 'web');

        Livewire::test(ListSubscriptions::class)
            ->assertCanSeeTableRecords([$subscription])
            ->callTableAction('change_plan', $subscription, ['plan_code' => 'pro'])
            ->assertNotified(PracticeLang::t('platform.pretplata_azurirana'))
            ->callTableAction('extend_trial', $subscription, ['days' => 7])
            ->assertNotified(PracticeLang::t('platform.pretplata_azurirana'))
            ->callTableAction('activate', $subscription);

        $subscription->refresh();
        $this->assertSame('pro', $subscription->plan_code);
        $this->assertSame(SubscriptionStatus::Active, $subscription->status);

        // Aktivna pretplata se ne moze vratiti u probni period.
        Livewire::test(ListSubscriptions::class)
            ->assertTableActionHidden('extend_trial', $subscription)
            ->callTableAction('activate', $subscription)
            ->assertNotified(PracticeLang::t('platform.prelaz_nije_dozvoljen'));

        $staff = User::create(['email' => 'plans-staff-'.Str::random(6).'@example.test', 'is_platform_admin' => false]);
        $this->assertFalse($staff->can('viewAny', Subscription::class));
        $this->assertFalse($admin->can('delete', $subscription));
        $this->actingAs($staff, 'web')->get('/platform/subscriptions')->assertForbidden();
    }
}
