<?php

declare(strict_types=1);

namespace App\Filament\Practice\Pages;

use App\Domain\Billing\Plans\EntitlementService;
use App\Domain\Billing\Plans\EntitlementState;
use App\Domain\Billing\Plans\Plan;
use App\Enums\PlanFeature;
use App\Enums\PlanLimit;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeNavigationGroup;
use App\Models\Invoice;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

/**
 * Plan, probni period i potrosnja (P2-03). Pristup: billing.read (InvoicePolicy::viewAny) — vlasnik
 * i finansije. Stranica je samo za pregled: kupovina/promjena plana nije samouslužna dok nema
 * konfigurisane naplate pretplate (fail-closed); plan mijenja platformski admin.
 */
class PlanUsage extends Page
{
    protected string $view = 'filament.practice.pages.plan-usage';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string|UnitEnum|null $navigationGroup = PracticeNavigationGroup::Billing;

    protected static ?int $navigationSort = 4;

    protected static ?string $slug = 'plan';

    public static function getNavigationLabel(): string
    {
        return PracticeLang::t('practice.plans.nav');
    }

    public function getTitle(): string
    {
        return PracticeLang::t('practice.plans.title');
    }

    public static function canAccess(): bool
    {
        $user = Auth::user();

        return $user instanceof User && $user->can('viewAny', Invoice::class);
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $organizationId = app(TenantContext::class)->id();
        $entitlements = app(EntitlementService::class);
        $state = null;
        $rows = [];

        if ($organizationId !== null) {
            $state = $entitlements->state($organizationId);
            $rows = $this->usageRows($entitlements, $organizationId, $state->plan);
        }

        $localeCurrency = config('pricing.default_currency.'.app()->getLocale());
        $currency = is_string($localeCurrency) ? $localeCurrency : 'BAM';

        return [
            'state' => $state,
            'rows' => $rows,
            'features' => $state instanceof EntitlementState ? $this->featureRows($state->plan) : [],
            'plans' => $this->planRows($entitlements, $currency),
            'currency' => $currency,
            'contactEmail' => config('pricing.contact_email'),
            'daysLeft' => $state?->trialDaysLeft(),
        ];
    }

    /**
     * @return list<array{label: string, used: int, max: int|null, percent: int}>
     */
    private function usageRows(EntitlementService $entitlements, string $organizationId, Plan $plan): array
    {
        $rows = [];

        foreach (PlanLimit::cases() as $limit) {
            $used = $entitlements->usage($organizationId, $limit);
            $max = $plan->limit($limit);

            $rows[] = [
                'label' => PracticeLang::t('practice.plans.limits.'.$limit->value),
                'used' => $used,
                'max' => $max,
                'percent' => $max === null ? 0 : ($max === 0 ? 100 : min(100, (int) round($used / $max * 100))),
            ];
        }

        return $rows;
    }

    /**
     * @return list<array{label: string, enabled: bool}>
     */
    private function featureRows(Plan $plan): array
    {
        return array_map(
            static fn (PlanFeature $feature): array => ['label' => PracticeLang::t('practice.plans.features.'.$feature->value), 'enabled' => $plan->hasFeature($feature)],
            PlanFeature::cases(),
        );
    }

    /**
     * @return list<array{code: string, name: string, price: int|null, limits: array<string, string>, features: list<string>}>
     */
    private function planRows(EntitlementService $entitlements, string $currency): array
    {
        $catalog = $entitlements->catalog();
        $rows = [];

        foreach ($catalog->all() as $plan) {
            $limits = [];

            foreach (PlanLimit::cases() as $limit) {
                $max = $plan->limit($limit);
                $limits[$limit->value] = $max === null ? PracticeLang::t('practice.plans.unlimited') : (string) $max;
            }

            $rows[] = [
                'code' => $plan->code,
                'name' => PracticeLang::t('practice.plans.names.'.$plan->code),
                'price' => $catalog->monthlyPrice($plan, $currency),
                'limits' => $limits,
                'features' => array_map(static fn (string $feature): string => PracticeLang::t('practice.plans.features.'.$feature), $plan->features),
            ];
        }

        return $rows;
    }
}
