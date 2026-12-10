<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Privacy\AccountDeletionService;
use Illuminate\Console\Command;

final class ProcessAccountDeletions extends Command
{
    protected $signature = 'accounts:process-deletions';

    protected $description = 'Izvrsava zahtjeve za brisanje naloga kojima je istekao grace period (anonimizacija); blokirani zahtjevi ostaju zabiljezeni.';

    public function handle(AccountDeletionService $service): int
    {
        $this->info(sprintf('Izvrseno brisanja: %d.', $service->processDue()));

        return self::SUCCESS;
    }
}
