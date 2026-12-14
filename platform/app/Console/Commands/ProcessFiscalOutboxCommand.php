<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Billing\Fiscalization\Ofs\FiscalOutboxProcessor;
use App\Domain\Billing\Fiscalization\Ofs\FiscalRouting;
use App\Models\Organization;
use Illuminate\Console\Command;

/**
 * Obradjuje dospjele fiskalne zahtjeve (pending + needs_reconcile) svih organizacija. Ne radi
 * nista dok je platformski prekidac `enabled` iskljucen.
 */
final class ProcessFiscalOutboxCommand extends Command
{
    protected $signature = 'fiscal:process {--organization= : samo ova organizacija}';

    protected $description = 'Salje dospjele fiskalne zahtjeve (outbox) uredjaju.';

    public function handle(FiscalOutboxProcessor $processor): int
    {
        if (! FiscalRouting::globallyEnabled()) {
            $this->info('Fiskalizacija je iskljucena na platformi (enabled=false): nista se ne salje.');

            return self::SUCCESS;
        }

        $only = $this->option('organization');
        // Spisak organizacija dolazi iz `organizations` (bez RLS); outbox se cita po organizaciji.
        $ids = is_string($only) && $only !== ''
            ? [$only]
            : array_values(array_map('strval', Organization::query()->pluck('id')->all()));

        $total = 0;

        foreach ($ids as $organizationId) {
            $total += $processor->processDue($organizationId);
        }

        $this->info(sprintf('Obradjeno %d zahtjeva.', $total));

        return self::SUCCESS;
    }
}
