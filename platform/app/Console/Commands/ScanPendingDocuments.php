<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Jobs\ScanDocument;
use App\Models\Organization;
use App\Support\Tenancy\SetsPostgresTenantVariable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Hvata dokumente koji su ostali `pending` (skener bio nedostupan, posao iscrpio pokusaje) i
 * ponovo ih salje na skeniranje. Ide po ordinacijama jer `documents` ima RLS.
 */
final class ScanPendingDocuments extends Command
{
    protected $signature = 'documents:scan-pending {--older-than=10 : Minuta od otpremanja}';

    protected $description = 'Ponovo salje na antivirus skeniranje dokumente koji su ostali pending';

    public function handle(SetsPostgresTenantVariable $variable): int
    {
        if (! config('services.clamav.enabled')) {
            $this->line('ClamAV je iskljucen (CLAMAV_ENABLED=false).');

            return self::SUCCESS;
        }

        $cutoff = now()->subMinutes((int) $this->option('older-than'));
        $count = 0;

        foreach (Organization::query()->pluck('id')->filter(fn ($id): bool => is_string($id)) as $organizationId) {
            /** @var string $organizationId */
            $ids = DB::transaction(function () use ($variable, $organizationId, $cutoff): array {
                $variable->set($organizationId);

                return DB::table('documents')
                    ->where('organization_id', $organizationId)
                    ->where('malware_status', 'pending')
                    ->where('created_at', '<', $cutoff)
                    ->limit(200)
                    ->pluck('id')
                    ->all();
            });

            foreach (array_filter($ids, 'is_string') as $id) {
                ScanDocument::dispatch($id, $organizationId);
                $count++;
            }
        }

        $this->info("Poslato na skeniranje: {$count}");

        return self::SUCCESS;
    }
}
