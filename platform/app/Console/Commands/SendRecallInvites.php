<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Scheduling\RecallInviteService;
use App\Models\Organization;
use App\Support\Tenancy\SetsPostgresTenantVariable;
use App\Support\Tenancy\TenantContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Port iz dental-saas PX-32: automatski pozivi za ponovni termin, samo klijentima s aktivnim marketinskim
 * pristankom za namjenu `recall`. RecallInviteService::invite() ga provjerava jos jednom (nijedna poruka bez pristanka).
 */
final class SendRecallInvites extends Command
{
    protected $signature = 'clients:recall-invites {--months=6 : Mjeseci od zadnje zavrsene posjete} {--cooldown=180 : Minimalan razmak izmedju poziva istom klijentu (dani)}';

    protected $description = 'Salje poziv za ponovni termin klijentima s marketinskim pristankom koji dugo nisu dolazili.';

    public function handle(RecallInviteService $recall, TenantContext $tenantContext, SetsPostgresTenantVariable $variable): int
    {
        $months = max(1, (int) $this->option('months'));
        $cooldown = max(1, (int) $this->option('cooldown'));
        $sent = 0;

        foreach (Organization::query()->pluck('id')->all() as $organizationId) {
            if (! is_string($organizationId)) {
                continue;
            }

            $sent += DB::transaction(function () use ($organizationId, $recall, $tenantContext, $variable, $months, $cooldown): int {
                $variable->set($organizationId);

                return $tenantContext->runFor($organizationId, function () use ($recall, $months, $cooldown): int {
                    $count = 0;

                    foreach ($recall->due($months) as $row) {
                        if ($row['consented'] && $recall->invite($row['last_appointment_id'], $cooldown)) {
                            $count++;
                        }
                    }

                    return $count;
                });
            });
        }

        $this->info(sprintf('Poslano %d poziva za ponovni termin.', $sent));

        return self::SUCCESS;
    }
}
