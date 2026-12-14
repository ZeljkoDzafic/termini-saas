<?php

namespace App\Support\MailRotation\Console;

use App\Support\MailRotation\DnsChecker;
use App\Support\MailRotation\ProviderRegistry;
use Illuminate\Console\Command;

class MailRotationCheckCommand extends Command
{
    protected $signature = 'mail:rotation:check {--provider= : Only this provider}';

    protected $description = 'Mail rotation: check sender-domain DNS (SPF include, DKIM selector, DMARC) per provider. Sends no mail.';

    public function handle(ProviderRegistry $registry, DnsChecker $dns): int
    {
        $missing = 0;
        foreach ($registry->all() as $p) {
            $only = $this->option('provider');
            if (is_string($only) && $only !== '' && $only !== $p->name) {
                continue;
            }
            if (! $p->enabled) {
                $this->line("<fg=gray>{$p->name}: disabled, skipped</>");

                continue;
            }
            $this->info("{$p->name} ({$p->fromAddress})");
            if (! $p->isConfigured()) {
                $this->error('  not configured: host, username, password and a valid from_address are required');
                $missing++;
            }
            foreach ($dns->check($p) as $r) {
                $line = sprintf('  [%s] %s: %s', strtoupper($r['status']), $r['check'], $r['detail']);
                match ($r['status']) {
                    'ok' => $this->line($line),
                    'missing' => $this->error($line),
                    default => $this->warn($line),
                };
                $missing += $r['status'] === 'missing' ? 1 : 0;
            }
        }
        $this->line($missing === 0 ? 'No missing records.' : "{$missing} problem(s) found: add the records above at your DNS host.");

        return $missing === 0 ? self::SUCCESS : self::FAILURE;
    }
}
