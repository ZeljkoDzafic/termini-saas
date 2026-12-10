<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Documents\RetentionReport;
use Illuminate\Console\Command;

/**
 * Izvjestaj o retention stanju (samo citanje; ne mijenja nista). `--json` za ops alate.
 */
final class DocumentRetentionReport extends Command
{
    protected $signature = 'documents:retention-report {--json : Ispis kao JSON}';

    protected $description = 'Izvjestaj: koliko je dokumenata po biznisu oznaceno za uklanjanje, isteklo i zabiljezeno (samo brojevi)';

    public function handle(RetentionReport $report): int
    {
        $rows = $report->rows();

        if ($this->option('json')) {
            $this->line((string) json_encode($rows, JSON_THROW_ON_ERROR));

            return self::SUCCESS;
        }

        $this->table(['Biznis', 'Oznaceno', 'Isteklo', 'Zabiljezeno', 'Najraniji rok'], array_map(
            fn (array $r): array => [$r['organization'], $r['marked'], $r['eligible'], $r['flagged'], $r['next_retain_until'] ?? '-'],
            $rows,
        ));

        return self::SUCCESS;
    }
}
