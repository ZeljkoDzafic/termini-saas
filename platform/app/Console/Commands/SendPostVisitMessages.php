<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Scheduling\PostVisitService;
use App\Models\Organization;
use App\Support\Tenancy\SetsPostgresTenantVariable;
use App\Support\Tenancy\TenantContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class SendPostVisitMessages extends Command
{
    protected $signature = 'appointments:post-visit';

    protected $description = 'Salje zahvalnicu sa linkom za ocjenu pacijentima 2-48 h nakon zavrsenog termina (jednom po terminu).';

    public function handle(PostVisitService $postVisit, TenantContext $tenantContext, SetsPostgresTenantVariable $variable): int
    {
        $sent = 0;

        foreach (Organization::query()->pluck('id')->all() as $organizationId) {
            if (! is_string($organizationId)) {
                continue;
            }

            // Komanda nema HTTP middleware: RLS varijabla u transakciji, po ordinaciji.
            $sent += DB::transaction(function () use ($organizationId, $postVisit, $tenantContext, $variable): int {
                $variable->set($organizationId);

                return $tenantContext->runFor($organizationId, function () use ($postVisit): int {
                    $count = 0;

                    foreach ($postVisit->due() as $appointment) {
                        $count += $postVisit->send($appointment) ? 1 : 0;
                    }

                    return $count;
                });
            });
        }

        $this->info(sprintf('Poslano %d zahvalnica.', $sent));

        return self::SUCCESS;
    }
}
