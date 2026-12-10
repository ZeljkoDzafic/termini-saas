<?php

declare(strict_types=1);

namespace Tests\Feature\Platform;

use App\Domain\Platform\SystemStatus;
use App\Models\Organization;
use App\Models\Subscription;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class SystemStatusMrrTest extends TestCase
{
    use DatabaseTransactions;

    public function test_mrr_uses_plan_catalog_prices_for_pro_and_business(): void
    {
        DB::table('subscriptions')->delete();

        foreach (['start' => 'active', 'pro' => 'active', 'business' => 'active', 'free' => 'active'] as $plan => $status) {
            $org = Organization::create(['legal_name' => 'MRR '.uniqid(), 'public_name' => 'MRR', 'country_code' => 'BA']);
            Subscription::create(['organization_id' => $org->id, 'plan_code' => $plan, 'status' => $status]);
        }

        $org = Organization::create(['legal_name' => 'MRR '.uniqid(), 'public_name' => 'MRR', 'country_code' => 'BA']);
        Subscription::create(['organization_id' => $org->id, 'plan_code' => 'pro', 'status' => 'trialing']);

        $growth = app(SystemStatus::class)->growth();

        // 25 (start) + 49 (pro) + 89 (business); free i trialing se ne računaju.
        $this->assertSame(25 + 49 + 89, $growth['mrr_bam']);
    }
}
