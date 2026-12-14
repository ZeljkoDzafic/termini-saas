<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Billing\Fiscalization\Ofs\FiscalOutboxProcessor;
use App\Domain\Billing\Fiscalization\Ofs\FiscalRouting;
use App\Models\FiscalOutbox;
use App\Models\Organization;
use App\Support\Tenancy\RunsInOrganization;
use Illuminate\Console\Command;

/**
 * Razrjesava zahtjeve nepoznatog ishoda (needs_reconcile): za svaki provjerava RequestId kod
 * uredjaja (GET /api/invoices/request/{id}). Postoji racun -> sent; prazno unutar prozora ->
 * ponovo slanje (isti RequestId); prozor istekao -> ostaje za ljudsku provjeru i ispisuje se.
 */
final class ReconcileFiscalOutboxCommand extends Command
{
    protected $signature = 'fiscal:reconcile {--organization= : samo ova organizacija} {--force : zanemari vrijeme sljedeceg pokusaja} {--resend= : ID reda; SAMO nakon sto je covjek na uredjaju potvrdio da racun nije fiskalizovan (zahtijeva --organization)}';

    protected $description = 'Razrjesava fiskalne zahtjeve nepoznatog ishoda (provjera po RequestId).';

    public function handle(FiscalOutboxProcessor $processor, RunsInOrganization $runner): int
    {
        if (! FiscalRouting::globallyEnabled()) {
            $this->info('Fiskalizacija je iskljucena na platformi (enabled=false): nista se ne salje.');

            return self::SUCCESS;
        }

        $resend = $this->option('resend');
        $only = $this->option('organization');

        if (is_string($resend) && $resend !== '') {
            return $this->resend($resend, is_string($only) ? $only : '', $runner);
        }

        $ids = is_string($only) && $only !== ''
            ? [$only]
            : array_values(array_map('strval', Organization::query()->pluck('id')->all()));

        $force = (bool) $this->option('force');
        $processed = 0;
        $manual = 0;

        foreach ($ids as $organizationId) {
            $processed += $processor->processDue($organizationId, FiscalOutbox::NEEDS_RECONCILE, $force);

            /** @var int $stuck */
            $stuck = $runner->run($organizationId, fn (): int => FiscalOutbox::withoutTenantScope()
                ->where('organization_id', $organizationId)
                ->where('status', FiscalOutbox::NEEDS_RECONCILE)
                ->where('last_error_class', 'reconcile_window_expired')
                ->count());

            $manual += $stuck;
        }

        $this->info(sprintf('Obradjeno %d zahtjeva nepoznatog ishoda.', $processed));

        if ($manual > 0) {
            $this->warn(sprintf('%d zahtjeva zahtijeva ljudsku provjeru na uredjaju (prozor provjere istekao).', $manual));
        }

        return self::SUCCESS;
    }

    /**
     * Rucno oslobadjanje reda cije se provjera ne moze automatski razrijesiti (prozor istekao).
     * Odgovornost je operatera: prije ovoga mora potvrditi na uredjaju da racun ne postoji.
     */
    private function resend(string $id, string $organizationId, RunsInOrganization $runner): int
    {
        if ($organizationId === '') {
            $this->error('--resend zahtijeva --organization.');

            return self::FAILURE;
        }

        $done = $runner->run($organizationId, function () use ($id, $organizationId): bool {
            $entry = FiscalOutbox::withoutTenantScope()->where('organization_id', $organizationId)->whereKey($id)->lockForUpdate()->first();

            if (! $entry instanceof FiscalOutbox || $entry->status !== FiscalOutbox::NEEDS_RECONCILE) {
                return false;
            }

            $entry->forceFill(['status' => FiscalOutbox::PENDING, 'posted_at' => null, 'next_attempt_at' => now(), 'last_error_class' => 'manual_resend'])->save();

            return true;
        });

        if (! $done) {
            $this->error('Red nije pronadjen ili nije u statusu needs_reconcile.');

            return self::FAILURE;
        }

        $this->info('Red je vracen u pending; sljedeci fiscal:process ga salje.');

        return self::SUCCESS;
    }
}
