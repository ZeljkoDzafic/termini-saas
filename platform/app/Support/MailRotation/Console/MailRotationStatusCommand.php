<?php

namespace App\Support\MailRotation\Console;

use App\Support\MailRotation\RotationStatus;
use Illuminate\Console\Command;

class MailRotationStatusCommand extends Command
{
    protected $signature = 'mail:rotation:status {--json : Machine readable output}';

    protected $description = 'Mail rotation: per-provider usage, remaining quota today / this hour / this month and circuit state';

    public function handle(RotationStatus $status): int
    {
        $rows = $status->providers();
        if ($this->option('json')) {
            $this->line((string) json_encode(['summary' => $status->summary(), 'providers' => $rows], JSON_PRETTY_PRINT));

            return self::SUCCESS;
        }

        $this->table(
            ['Provider', 'State', 'Hour', 'Day', 'Month', 'Used %', 'Failures', 'From'],
            array_map(fn ($r) => [
                $r['name'], $r['state'], self::fmt($r['quota']['hour']), self::fmt($r['quota']['day']), self::fmt($r['quota']['month']),
                round($r['usage_ratio'] * 100).'%'.($r['near_limit'] === true ? ' !' : ''), $r['circuit']['failures'], $r['from_address'] ?: '-',
            ], $rows),
        );

        $s = $status->summary();
        $this->line("Strategy: {$s['strategy']}, environment: {$s['environment']}, usable providers: {$s['usable']}");
        if ($s['all_near_limit']) {
            $this->warn('All usable providers are near their quota limit.');
        }

        return self::SUCCESS;
    }

    /** @param array{used:int, limit:?int, remaining:?int, effective:?int, resets_in:int} $q */
    private static function fmt(array $q): string
    {
        return $q['limit'] === null ? $q['used'].' / -' : $q['used'].' / '.$q['limit'].' (left '.$q['remaining'].')';
    }
}
