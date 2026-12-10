<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Messaging\BulkMessageService;
use App\Models\BulkMessage;
use App\Support\Tenancy\SetsPostgresTenantVariable;
use App\Support\Tenancy\TenantContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;

/**
 * Salje masovnu obavijest u pozadini (moze biti stotine klijenata). Radnik u redu nema HTTP
 * middleware: RLS varijabla se postavlja ovdje, u transakciji.
 */
final class SendBulkMessage implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public function __construct(public readonly string $bulkMessageId, public readonly string $organizationId) {}

    public function handle(BulkMessageService $service, TenantContext $tenant, SetsPostgresTenantVariable $variable): void
    {
        DB::transaction(function () use ($service, $tenant, $variable): void {
            $variable->set($this->organizationId);

            $tenant->runFor($this->organizationId, function () use ($service): void {
                $bulk = BulkMessage::query()->find($this->bulkMessageId);

                if ($bulk instanceof BulkMessage) {
                    $service->deliver($bulk);
                }
            });
        });
    }
}
