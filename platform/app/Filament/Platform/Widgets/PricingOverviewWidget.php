<?php

declare(strict_types=1);

namespace App\Filament\Platform\Widgets;

use App\Models\User;
use App\Support\Pricing\PricingCatalog;
use Filament\Widgets\Widget;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Samo citanje: cjenovnik (plan, cijena iz config/pricing.php, broj ordinacija na planu) uz pregled sistema. Cijene se
 * mijenjaju iskljucivo u config/pricing.php. Tabela `subscriptions` nema RLS (vidi SystemStatus).
 */
final class PricingOverviewWidget extends Widget
{
    protected string $view = 'filament.platform.widgets.pricing-overview';

    protected static ?int $sort = 20;

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        $user = Auth::user();

        return $user instanceof User && $user->is_platform_admin;
    }

    /** @return list<array{name: string, plan_code: string, prices: array<string, string|null>, organizations: int}> */
    public function getRows(): array
    {
        $catalog = app(PricingCatalog::class);

        /** @var array<string, int> $counts */
        $counts = [];
        $rows = DB::table('subscriptions')->whereIn('status', ['trialing', 'active', 'past_due'])
            ->selectRaw('plan_code, count(distinct organization_id) as n')->groupBy('plan_code')->get();
        foreach ($rows as $row) {
            $counts[is_string($row->plan_code) ? $row->plan_code : ''] = is_numeric($row->n) ? (int) $row->n : 0;
        }

        $out = [];
        foreach ($catalog->plans() as $plan) {
            $prices = [];
            foreach ($plan['prices'] as $currency => $amount) {
                $prices[$currency] = $amount === null ? null : $catalog->money($currency, $amount);
            }
            $out[] = ['name' => $catalog->planName($plan['key']), 'plan_code' => $plan['plan_code'], 'prices' => $prices, 'organizations' => $counts[$plan['plan_code']] ?? 0];
        }

        return $out;
    }
}
