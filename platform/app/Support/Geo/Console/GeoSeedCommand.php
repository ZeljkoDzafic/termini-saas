<?php

namespace App\Support\Geo\Console;

use App\Support\Geo\GeoSeeder;
use Illuminate\Console\Command;

class GeoSeedCommand extends Command
{
    protected $signature = 'geo:seed {--path= : Path to geo.json (default: config geo.data_path)}';

    protected $description = 'Load countries, regions and cities from geo.json (idempotent upsert; never deletes)';

    public function handle(GeoSeeder $seeder): int
    {
        $r = $seeder->run($this->option('path') ?: null);
        $this->info(sprintf('geo: %d countries, %d regions, %d cities upserted, %d deactivated.', $r['countries'], $r['regions'], $r['cities'], $r['deactivated']));

        return self::SUCCESS;
    }
}
