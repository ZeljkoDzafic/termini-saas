<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Billing\Packages\PackageService;
use App\Domain\Billing\Vouchers\VoucherService;
use App\Models\Organization;
use App\Support\Audit\AuditLogger;
use App\Support\Tenancy\SetsPostgresTenantVariable;
use App\Support\Tenancy\TenantContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * T-09: bonovi i paketi kojima je istekao rok prelaze u `expired` (preostali saldo/termini se
 * poništavaju uz red u dnevniku). Idempotentna po pozivu. Komanda nema HTTP middleware, pa RLS
 * promjenljiva ide u transakciji, po biznisu (isti obrazac kao appointments:send-reminders).
 * Scheduler: Schedule::command('billing:expire-vouchers-and-packages')->dailyAt('03:30').
 */
final class ExpireVouchersAndPackages extends Command
{
    protected $signature = 'billing:expire-vouchers-and-packages';

    protected $description = 'Istice poklon bonove i pakete termina kojima je prosao rok.';

    public function handle(VoucherService $vouchers, PackageService $packages, TenantContext $tenantContext, SetsPostgresTenantVariable $variable, AuditLogger $audit): int
    {
        $expiredVouchers = 0;
        $expiredPackages = 0;

        foreach (Organization::query()->get(['id']) as $organization) {
            $organizationId = $organization->id;
            [$v, $p] = DB::transaction(function () use ($organizationId, $vouchers, $packages, $tenantContext, $variable): array {
                $variable->set($organizationId);

                return $tenantContext->runFor($organizationId, static fn (): array => [$vouchers->expireDue(), $packages->expireDue()]);
            });

            $expiredVouchers += $v;
            $expiredPackages += $p;
        }

        $audit->flush();
        $this->info(sprintf('Isteklo bonova: %d, paketa: %d.', $expiredVouchers, $expiredPackages));

        return self::SUCCESS;
    }
}
