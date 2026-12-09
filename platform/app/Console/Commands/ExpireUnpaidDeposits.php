<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Billing\Deposits\DepositService;
use App\Models\Organization;
use App\Support\Audit\AuditLogger;
use App\Support\Tenancy\SetsPostgresTenantVariable;
use App\Support\Tenancy\TenantContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * T-10: termin koji ceka uplatu depozita (status `held`) se oslobadja kad istekne rok
 * (locations.deposit_hold_minutes), a racun depozita se stornira. Idempotentna po pozivu.
 * Komanda nema HTTP middleware, pa RLS promjenljiva ide u transakciji, po biznisu (isti obrazac kao
 * appointments:send-reminders). Scheduler: Schedule::command('deposits:expire-unpaid')->everyFiveMinutes().
 */
final class ExpireUnpaidDeposits extends Command
{
    protected $signature = 'deposits:expire-unpaid';

    protected $description = 'Oslobadja termine kojima je istekao rok za uplatu depozita.';

    public function handle(DepositService $deposits, TenantContext $tenantContext, SetsPostgresTenantVariable $variable, AuditLogger $audit): int
    {
        $expired = 0;

        foreach (Organization::query()->get(['id']) as $organization) {
            $organizationId = $organization->id;
            $expired += (int) DB::transaction(function () use ($organizationId, $deposits, $tenantContext, $variable): int {
                $variable->set($organizationId);

                return $tenantContext->runFor($organizationId, static fn (): int => $deposits->expireDue());
            });
        }

        $audit->flush();
        $this->info(sprintf('Isteklo depozita: %d.', $expired));

        return self::SUCCESS;
    }
}
