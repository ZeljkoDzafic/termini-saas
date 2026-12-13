<?php

declare(strict_types=1);

namespace Tests\Feature\Authorization;

use App\Domain\Billing\Plans\EntitlementService;
use App\Domain\Billing\Subscriptions\SubscriptionBillingService;
use App\Domain\Billing\Subscriptions\SubscriptionEvent;
use App\Domain\Billing\SubscriptionService;
use App\Domain\Marketplace\SponsoredPlacementService;
use App\Models\Location;
use App\Models\Organization;
use App\Models\SponsoredCampaign;
use App\Models\Subscription;
use App\Support\Tenancy\CrossTenantAccess;
use App\Support\Tenancy\RunsInTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Authorization\Support\TenantOwnedRowFactory;
use Tests\Support\RestrictedDatabaseRole;
use Tests\TestCase;

/**
 * `subscriptions` i `sponsored_campaigns` (migracija 000306) pod PRODUKCIJSKOM DB ulogom: bez konteksta nema redova, biznis A ne vidi B, platforma vidi sve,
 * a sistemski tokovi (plan u javnom toku, istek probnog perioda, webhook naplate, javna oznaka sponzorstva) rade bez HTTP konteksta biznisa.
 * Nije zamjena za provjeru na stagingu sa stvarnom ulogom.
 */
final class SubscriptionsAndCampaignsRlsTest extends TestCase
{
    use DatabaseTransactions;
    use RestrictedDatabaseRole;

    /**
     * @return array<string, array{class-string<Model>, string}>
     */
    public static function tables(): array
    {
        return [
            'subscriptions' => [Subscription::class, 'subscriptions'],
            'sponsored_campaigns' => [SponsoredCampaign::class, 'sponsored_campaigns'],
        ];
    }

    /**
     * @param  class-string<Model>  $model
     */
    #[DataProvider('tables')]
    public function test_tenant_context_platform_admin_and_fail_closed(string $model, string $table): void
    {
        $this->prepareRestrictedRole();
        $factory = new TenantOwnedRowFactory;
        $a = $this->organization();
        $b = $this->organization();
        $rowA = $factory->create($model, $a->id)->getKey();
        $rowB = $factory->create($model, $b->id)->getKey();
        assert(is_string($rowA) && is_string($rowB));
        // Kampanja iz fixture-a ne smije biti javno vidljiva, da test mjeri samo tenant i platformu.
        DB::table('sponsored_campaigns')->whereIn('id', [$rowA, $rowB])->update(['active' => false]);

        $this->asRestricted();
        $this->assertSame([], $this->ids($table, [$rowA, $rowB]), 'bez konteksta nema redova');

        /** @var list<string> $seenByA */
        $seenByA = RunsInTenant::run($a->id, fn (): array => $this->ids($table, [$rowA, $rowB]));
        $this->assertSame([$rowA], $seenByA);

        /** @var list<string> $seenByB */
        $seenByB = RunsInTenant::run($b->id, fn (): array => $this->ids($table, [$rowA, $rowB]));
        $this->assertSame([$rowB], $seenByB);

        /** @var list<string> $seenByPlatform */
        $seenByPlatform = CrossTenantAccess::asPlatformAdmin(fn (): array => $this->ids($table, [$rowA, $rowB]));
        sort($seenByPlatform);
        $expected = [$rowA, $rowB];
        sort($expected);
        $this->assertSame($expected, $seenByPlatform);

        $this->asRestricted();
        $this->assertSame(0, RunsInTenant::run($a->id, fn (): int => DB::table($table)->where('id', $rowB)->delete()), 'biznis A ne moze brisati red biznisa B');
    }

    public function test_only_an_active_campaign_in_its_period_is_publicly_visible(): void
    {
        $this->prepareRestrictedRole();
        $org = $this->organization();
        $location = (new TenantOwnedRowFactory)->create(Location::class, $org->id);
        $campaign = (new TenantOwnedRowFactory)->create(SponsoredCampaign::class, $org->id);
        $campaignId = $campaign->getKey();
        assert(is_string($campaignId) && $location instanceof Location);
        DB::table('sponsored_campaigns')->where('id', $campaignId)->update([
            'location_id' => $location->id,
            'active' => true,
            'period' => DB::raw("tstzrange(now() - interval '1 day', now() + interval '1 day')"),
        ]);

        $this->asRestricted();
        $this->assertSame(1, DB::table('sponsored_campaigns')->where('id', $campaignId)->count(), 'aktivna kampanja se vidi bez konteksta (javni imenik)');
        $this->assertSame($campaignId, app(SponsoredPlacementService::class)->activeCampaignFor($location)?->id);
        $this->assertSame(0, DB::table('sponsored_campaigns')->where('id', $campaignId)->update(['budget' => 1]), 'javno citanje ne daje pravo pisanja');

        $this->asOwner();
        DB::table('sponsored_campaigns')->where('id', $campaignId)->update(['active' => false]);
        $this->asRestricted();
        $this->assertSame(0, DB::table('sponsored_campaigns')->where('id', $campaignId)->count(), 'neaktivna se ne vidi');

        $this->asOwner();
        DB::table('sponsored_campaigns')->where('id', $campaignId)->update([
            'active' => true,
            'period' => DB::raw("tstzrange(now() - interval '3 day', now() - interval '2 day')"),
        ]);
        $this->asRestricted();
        $this->assertSame(0, DB::table('sponsored_campaigns')->where('id', $campaignId)->count(), 'istekla se ne vidi');
    }

    public function test_plan_resolution_works_without_a_business_context(): void
    {
        $this->prepareRestrictedRole();
        $org = $this->organization();
        $other = $this->organization();
        $this->asOwner();
        Subscription::create(['organization_id' => $org->id, 'plan_code' => 'pro', 'status' => 'active']);
        Subscription::create(['organization_id' => $other->id, 'plan_code' => 'start', 'status' => 'active']);

        $this->asRestricted();
        $entitlements = app(EntitlementService::class);
        $this->assertSame('pro', $entitlements->plan($org->id)->code, 'plan se cita u kontekstu tog biznisa, ne fail-closed na free');
        $this->assertSame('start', $entitlements->plan($other->id)->code);

        // Unutar tudjeg konteksta ne cure ni kontekst ni redovi.
        $seen = RunsInTenant::run($org->id, function () use ($entitlements, $other): array {
            return [$entitlements->plan($other->id)->code, DB::table('subscriptions')->count()];
        });
        $this->assertSame(['start', 1], $seen);
    }

    public function test_expiring_trials_and_webhook_run_as_the_system_under_restricted_role(): void
    {
        $this->prepareRestrictedRole();
        $org = $this->organization();
        $this->asOwner();
        $subscription = Subscription::create(['organization_id' => $org->id, 'plan_code' => 'pro', 'status' => 'trialing']);
        DB::table('subscriptions')->where('id', $subscription->id)->update(['current_period' => DB::raw("tstzrange(now() - interval '20 day', now() - interval '1 day')")]);

        $this->asRestricted();
        $this->assertSame(1, app(SubscriptionService::class)->expireDueTrials());

        $this->asOwner();
        $row = DB::table('subscriptions')->where('id', $subscription->id)->first();
        assert($row !== null);
        $this->assertSame('free', $row->plan_code);
        $this->assertSame('active', $row->status);

        $this->asRestricted();
        $outcome = app(SubscriptionBillingService::class)->handle(new SubscriptionEvent('stripe', 'evt-rls-1', SubscriptionEvent::ACTIVATED, $org->id, 'start', 'ref-rls-1'));
        $this->assertSame('applied', $outcome);

        $this->asOwner();
        $row = DB::table('subscriptions')->where('id', $subscription->id)->first();
        assert($row !== null);
        $this->assertSame('start', $row->plan_code);
        $this->assertSame('ref-rls-1', $row->provider_reference);
    }

    /**
     * @param  list<string>  $ids
     * @return list<string>
     */
    private function ids(string $table, array $ids): array
    {
        $found = [];

        foreach (DB::table($table)->whereIn('id', $ids)->pluck('id') as $id) {
            if (is_string($id)) {
                $found[] = $id;
            }
        }

        return $found;
    }

    private function organization(): Organization
    {
        return Organization::create(['legal_name' => 'RLS Sub '.uniqid(), 'public_name' => 'RLS Sub', 'country_code' => 'BA']);
    }
}
