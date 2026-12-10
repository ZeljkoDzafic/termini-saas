<?php

declare(strict_types=1);

namespace App\Domain\Documents;

use App\Models\Document;
use App\Models\Organization;
use App\Support\Tenancy\SetsPostgresTenantVariable;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * Izvjestaj o retention stanju dokumenata po biznisu (pregled za administratora, spec 003 FR retention).
 * Samo brojevi i naziv biznisa: nikad nazivi fajlova ni identiteti pacijenata. Cita (nikad ne
 * mijenja, ne brise), po biznisu u vlastitoj transakciji jer `documents` ima RLS.
 *
 * @phpstan-type Row array{organization_id: string, organization: string, marked: int, eligible: int, flagged: int, next_retain_until: ?string}
 */
final class RetentionReport
{
    public function __construct(
        private readonly RetentionPolicyService $retention,
        private readonly SetsPostgresTenantVariable $variable,
        private readonly TenantContext $tenant,
    ) {}

    /**
     * @return list<Row>
     */
    public function rows(): array
    {
        $rows = [];

        foreach (Organization::query()->orderBy('public_name')->get(['id', 'public_name']) as $organization) {
            $rows[] = DB::transaction(function () use ($organization): array {
                $this->variable->set($organization->id);

                return $this->tenant->runFor($organization->id, function () use ($organization): array {
                    $marked = $eligible = $flagged = 0;
                    $next = null;

                    $documents = Document::query()
                        ->where('organization_id', $organization->id)
                        ->whereRaw("metadata->'retention'->>'status' = ?", ['marked_for_deletion'])
                        ->lazyById(200);

                    foreach ($documents as $document) {
                        $marked++;

                        if ($this->retention->isEligibleForPhysicalRemoval($document)) {
                            $eligible++;
                        }

                        $retention = ($document->metadata ?? [])['retention'] ?? [];

                        if (is_array($retention) && isset($retention['eligible_flagged_at'])) {
                            $flagged++;
                        }

                        $until = is_array($retention) && is_string($retention['retain_until'] ?? null) ? $retention['retain_until'] : null;

                        if ($until !== null && ($next === null || $until < $next)) {
                            $next = $until;
                        }
                    }

                    return [
                        'organization_id' => $organization->id,
                        'organization' => (string) $organization->public_name,
                        'marked' => $marked,
                        'eligible' => $eligible,
                        'flagged' => $flagged,
                        'next_retain_until' => $next,
                    ];
                });
            });
        }

        return $rows;
    }
}
