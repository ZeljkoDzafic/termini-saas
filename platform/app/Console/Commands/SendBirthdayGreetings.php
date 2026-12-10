<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Crm\BirthdayGreetingService;
use App\Models\Organization;
use App\Support\Tenancy\SetsPostgresTenantVariable;
use App\Support\Tenancy\TenantContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class SendBirthdayGreetings extends Command
{
    protected $signature = 'crm:birthday-greetings';

    protected $description = 'Salje rodjendanske cestitke klijentima sa pristankom za marketing (biznisi koji su ukljucili cestitke).';

    public function handle(BirthdayGreetingService $service, TenantContext $tenantContext, SetsPostgresTenantVariable $variable): int
    {
        $sent = 0;

        foreach (Organization::query()->get() as $organization) {
            // Komanda nema HTTP middleware: RLS varijabla u transakciji, po biznisu.
            $sent += DB::transaction(function () use ($organization, $service, $tenantContext, $variable): int {
                $variable->set($organization->id);

                return $tenantContext->runFor($organization->id, fn (): int => $service->run($organization));
            });
        }

        $this->info(sprintf('Poslano %d cestitki.', $sent));

        return self::SUCCESS;
    }
}
