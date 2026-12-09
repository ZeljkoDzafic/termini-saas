<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Billing\SubscriptionService;
use App\Support\Audit\AuditLogger;
use Illuminate\Console\Command;

/**
 * P2-03: biznisu kojem je istekao probni period plan pada na `free` (podaci ostaju, vaze
 * ogranicenja Free plana). Bez prave naplate pretplate ovo je jedini automatski prelaz; placeni plan
 * ponovo dodjeljuje platformski admin. Idempotentna: pretplate vec spustene na `free` nisu `trialing`.
 * Scheduler: Schedule::command('subscriptions:expire-trials')->dailyAt('02:30') u routes/console.php.
 */
final class ExpireSubscriptionTrials extends Command
{
    protected $signature = 'subscriptions:expire-trials';

    protected $description = 'Spusta biznise kojima je istekao probni period na Free plan.';

    public function handle(SubscriptionService $subscriptions, AuditLogger $audit): int
    {
        $count = $subscriptions->expireDueTrials();
        // CLI nema AuditRequest middleware koji prazni bafer pa se prazni ovdje.
        $audit->flush();

        $this->info("Istekao probni period: {$count}");

        return self::SUCCESS;
    }
}
