<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\CalendarSync\CalendarSyncFeature;
use App\Domain\CalendarSync\CalendarSyncService;
use App\Models\CalendarConnection;
use App\Models\Organization;
use App\Support\Tenancy\SetsPostgresTenantVariable;
use App\Support\Tenancy\TenantContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class PullExternalCalendars extends Command
{
    protected $signature = 'calendar:sync-pull';

    protected $description = 'Uvozi zauzeca iz vanjskih kalendara pruzaoca (Google) kao odsustva; radi samo kad je sinhronizacija ukljucena.';

    public function handle(CalendarSyncService $sync, TenantContext $tenantContext, SetsPostgresTenantVariable $variable): int
    {
        if (! CalendarSyncFeature::googleEnabled()) {
            $this->comment('Google sinhronizacija je iskljucena (feature flag ili kredencijali).');

            return self::SUCCESS;
        }

        $imported = 0;

        foreach (Organization::query()->pluck('id')->all() as $organizationId) {
            if (! is_string($organizationId)) {
                continue;
            }

            $imported += DB::transaction(function () use ($organizationId, $sync, $tenantContext, $variable): int {
                $variable->set($organizationId);

                return $tenantContext->runFor($organizationId, function () use ($sync): int {
                    $count = 0;

                    foreach (CalendarConnection::query()->where('pull_enabled', true)->where('status', '!=', 'disconnected')->get() as $connection) {
                        $count += $sync->pullBusy($connection);
                    }

                    return $count;
                });
            });
        }

        $this->info(sprintf('Uvezeno %d zauzeca.', $imported));

        return self::SUCCESS;
    }
}
