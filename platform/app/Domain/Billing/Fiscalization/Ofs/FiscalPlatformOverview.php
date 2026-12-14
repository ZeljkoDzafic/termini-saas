<?php

declare(strict_types=1);

namespace App\Domain\Billing\Fiscalization\Ofs;

use App\Models\Organization;
use App\Support\Tenancy\RunsInOrganization;

/**
 * Platformski pregled fiskalizacije: po biznisu samo mod, stanje uredjaja i brojevi reda.
 * Bez kljuceva, URL-ova i podataka o klijentima. Cita po biznisu u vlastitoj transakciji
 * (fiskalne tabele imaju RLS).
 *
 * @phpstan-type Row array{organization: string, mode: string, problem: string|null, ready: bool|null, checked_at: string|null, pending: int, needs_reconcile: int, failed: int}
 */
final class FiscalPlatformOverview
{
    public function __construct(
        private readonly RunsInOrganization $runner,
        private readonly FiscalSettingsService $settings,
    ) {}

    /**
     * @return list<Row>
     */
    public function rows(): array
    {
        $rows = [];

        foreach (Organization::query()->orderBy('public_name')->get(['id', 'public_name']) as $organization) {
            $row = $this->runner->run($organization->id, function () use ($organization): ?array {
                $setting = $this->settings->current($organization->id);

                if ($setting === null || ! $setting->mode->isActive()) {
                    return null;
                }

                $state = $setting->device_state;
                $summary = $this->settings->queueSummary($organization->id);

                return [
                    'organization' => $organization->public_name,
                    'mode' => $setting->mode->value,
                    'problem' => is_string($state['problem'] ?? null) ? $state['problem'] : null,
                    'ready' => is_bool($state['ready'] ?? null) ? $state['ready'] : null,
                    'checked_at' => is_string($state['checked_at'] ?? null) ? $state['checked_at'] : null,
                    'pending' => $summary['pending'],
                    'needs_reconcile' => $summary['needs_reconcile'],
                    'failed' => $summary['failed'],
                ];
            });

            if (is_array($row)) {
                /** @var Row $row */
                $rows[] = $row;
            }
        }

        return $rows;
    }
}
