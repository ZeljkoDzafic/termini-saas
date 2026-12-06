<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Documents\ClamAvScanner;
use App\Domain\Documents\MalwareScanQueue;
use App\Models\Document;
use App\Support\Tenancy\SetsPostgresTenantVariable;
use App\Support\Tenancy\TenantContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Skenira otpremljen dokument ClamAV-om i prebacuje ga iz `pending` u `clean` ili `infected`
 * (MalwareScanQueue). Dok skener ne odgovori, dokument ostaje `pending` i ne isporucuje se;
 * posao se ponavlja, a `documents:scan-pending` hvata ono sto je zapelo.
 */
final class ScanDocument implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [30, 120, 600, 1800];

    public function __construct(public readonly string $documentId, public readonly string $organizationId) {}

    public function handle(ClamAvScanner $scanner, MalwareScanQueue $queue, TenantContext $tenant, SetsPostgresTenantVariable $variable): void
    {
        // Radnik nema HTTP middleware: RLS varijabla ordinacije se postavlja ovdje, u transakciji.
        DB::transaction(function () use ($scanner, $queue, $tenant, $variable): void {
            $variable->set($this->organizationId);

            $tenant->runFor($this->organizationId, function () use ($scanner, $queue): void {
                $document = Document::query()
                    ->where('organization_id', $this->organizationId)
                    ->lockForUpdate()
                    ->find($this->documentId);

                if (! $document instanceof Document || $document->malware_status !== 'pending') {
                    return;
                }

                $bytes = (string) Storage::disk('s3')->get($document->object_key);

                $scanner->isClean($bytes) ? $queue->markClean($document) : $queue->markInfected($document);
            });
        });
    }
}
