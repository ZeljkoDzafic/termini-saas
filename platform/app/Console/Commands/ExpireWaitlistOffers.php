<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Scheduling\WaitlistOfferService;
use App\Models\Organization;
use App\Support\Tenancy\SetsPostgresTenantVariable;
use App\Support\Tenancy\TenantContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class ExpireWaitlistOffers extends Command
{
    protected $signature = 'waitlist:expire-offers';

    protected $description = 'Zatvara istekle ponude sa liste cekanja i nudi oslobodjeni termin sljedecem kandidatu.';

    public function handle(WaitlistOfferService $offers, TenantContext $tenantContext, SetsPostgresTenantVariable $variable): int
    {
        $expired = 0;

        foreach (Organization::query()->pluck('id')->all() as $organizationId) {
            if (! is_string($organizationId)) {
                continue;
            }

            // Komanda nema HTTP middleware: RLS varijabla u transakciji, po biznisu.
            $expired += DB::transaction(function () use ($organizationId, $offers, $tenantContext, $variable): int {
                $variable->set($organizationId);

                return $tenantContext->runFor($organizationId, fn (): int => $offers->expireStale());
            });
        }

        $this->info(sprintf('Isteklo %d ponuda.', $expired));

        return self::SUCCESS;
    }
}
