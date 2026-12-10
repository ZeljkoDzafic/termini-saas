<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Documents\RetentionPolicyService;
use App\Models\Document;
use App\Models\Organization;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use App\Support\Tenancy\SetsPostgresTenantVariable;
use App\Support\Tenancy\TenantContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Povezuje RetentionPolicyService sa operativnim tokom: nalazi dokumente koji su oznaceni za
 * uklanjanje i kojima je `retain_until` prosao.
 *
 * DRY-RUN JE PODRAZUMIJEVAN. Bez `--apply` komanda samo broji. Sa `--apply` jedino sto radi je
 * da u `metadata.retention.eligible_flagged_at` upise vrijeme i zapise audit dogadjaj
 * (`document.retention.eligible_flagged`). NIKAD ne poziva DELETE, ne brise objekat iz storage-a
 * i ne mijenja klinicki zapis — fizicko uklanjanje je rucni, odobren ops proces
 * (RetentionPolicyService, docs/security/SECURITY-PRIVACY.md § Retention). Ova komanda ni ne
 * oznacava dokumente za brisanje: bez retention rasporeda koji potvrdi vlasnik/DPO to ne smije
 * biti automatski.
 *
 * Ide po biznisima jer `documents` ima RLS. Izlaz i log nose samo brojeve — nikad nazive
 * fajlova ni identitete pacijenata.
 */
final class ReviewDocumentRetention extends Command
{
    protected $signature = 'documents:retention-review {--apply : Upisi oznaku i audit (podrazumijevano samo dry-run)}';

    protected $description = 'Dry-run (podrazumijevano) pregled dokumenata kojima je istekao retain_until; --apply ih samo oznaci, nikad ne brise';

    public function handle(
        RetentionPolicyService $retention,
        SetsPostgresTenantVariable $variable,
        TenantContext $tenant,
        AuditLogger $audit,
    ): int {
        $apply = (bool) $this->option('apply');
        $eligible = 0;
        $flagged = 0;

        foreach (Organization::query()->pluck('id')->filter(fn ($id): bool => is_string($id)) as $organizationId) {
            /** @var string $organizationId */
            DB::transaction(function () use ($variable, $tenant, $retention, $audit, $organizationId, $apply, &$eligible, &$flagged): void {
                $variable->set($organizationId);

                $tenant->runFor($organizationId, function () use ($retention, $audit, $organizationId, $apply, &$eligible, &$flagged): void {
                    $documents = Document::query()
                        ->where('organization_id', $organizationId)
                        ->whereRaw("metadata->'retention'->>'status' = ?", ['marked_for_deletion'])
                        ->lazyById(200);

                    foreach ($documents as $document) {
                        if (! $retention->isEligibleForPhysicalRemoval($document)) {
                            continue;
                        }

                        $eligible++;

                        if (! $apply || ! $retention->flagEligible($document)) {
                            continue;
                        }

                        $flagged++;
                        $audit->record(new AuditEvent(
                            action: 'document.retention.eligible_flagged',
                            resourceType: 'document',
                            resourceId: $document->id,
                            patientIdentityId: $document->patient_identity_id,
                            purpose: null,
                            consentGrantId: null,
                            result: 'allowed',
                            actingOrganizationId: $organizationId,
                        ));
                    }
                });
            });
        }

        $audit->flush();

        $mode = $apply ? 'apply' : 'dry-run';
        $this->info("Retention pregled ({$mode}): spremno za uklanjanje {$eligible}, novo oznaceno {$flagged}. Nista nije obrisano.");
        Log::info('documents.retention_review', ['mode' => $mode, 'eligible' => $eligible, 'flagged' => $flagged]);

        return self::SUCCESS;
    }
}
