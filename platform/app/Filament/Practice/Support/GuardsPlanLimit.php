<?php

declare(strict_types=1);

namespace App\Filament\Practice\Support;

use App\Domain\Billing\Plans\EntitlementService;
use App\Domain\Billing\Plans\PlanLimitExceededException;
use App\Enums\PlanLimit;
use App\Support\Tenancy\TenantContext;
use Filament\Notifications\Notification;
use Filament\Support\Exceptions\Halt;

/**
 * Za Create stranice resursa koje plan ogranicava (P2-03): prije snimanja pokazuje jasnu poruku
 * umjesto 500 greske. Tvrdu granicu drzi EnforcePlanLimits observer; ovo je samo UX sloj.
 */
trait GuardsPlanLimit
{
    protected function guardPlanLimit(PlanLimit $limit, ?string $providerId = null): void
    {
        $organizationId = app(TenantContext::class)->id();

        if ($organizationId === null) {
            return;
        }

        $entitlements = app(EntitlementService::class);

        // Drugi angazman vec brojanog pruzaoca ne povecava broj clanova tima.
        if ($limit === PlanLimit::Staff && $providerId !== null && $entitlements->providerIsCounted($organizationId, $providerId)) {
            return;
        }

        try {
            $entitlements->assertCanAdd($organizationId, $limit);
        } catch (PlanLimitExceededException $e) {
            Notification::make()
                ->title(PracticeLang::t('practice.plans.errors.limit_title'))
                ->body($e->getMessage())
                ->danger()
                ->send();

            throw new Halt;
        }
    }
}
