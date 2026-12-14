<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Billing\Fiscalization\Ofs\FiscalOutboxProcessor;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Salje jedan red fiskalnog outbox-a. Ponovne pokusaje vodi outbox (backoff + `fiscal:process`),
 * ne red poslova, zato tries=1: automatsko ponavljanje posla bi zaobislo provjeru ishoda.
 */
final class ProcessFiscalOutbox implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public function __construct(public readonly string $outboxId, public readonly string $organizationId) {}

    public function handle(FiscalOutboxProcessor $processor): void
    {
        $processor->process($this->outboxId, $this->organizationId);
    }
}
