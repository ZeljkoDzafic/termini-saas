<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Notifications\PracticeNoticeService;
use App\Models\PracticeNotice;
use App\Support\Tenancy\SetsPostgresTenantVariable;
use App\Support\Tenancy\TenantContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;

/**
 * Salje obavjestenje ordinacije u pozadini (moze biti stotine pacijenata).
 */
final class SendPracticeNotice implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public function __construct(public readonly string $noticeId, public readonly string $organizationId) {}

    public function handle(PracticeNoticeService $service, TenantContext $tenant, SetsPostgresTenantVariable $variable): void
    {
        // Radnik u redu nema HTTP middleware: RLS varijabla se postavlja ovdje, u transakciji
        // (bez nje produkcijska uloga pod RLS ne vidi ni obavjestenje ni termine).
        DB::transaction(function () use ($service, $tenant, $variable): void {
            $variable->set($this->organizationId);

            $tenant->runFor($this->organizationId, function () use ($service): void {
                $notice = PracticeNotice::query()->find($this->noticeId);

                if ($notice instanceof PracticeNotice && $notice->status === 'queued') {
                    $service->deliver($notice);
                }
            });
        });
    }
}
