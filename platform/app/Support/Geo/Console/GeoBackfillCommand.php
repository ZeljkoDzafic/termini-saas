<?php

namespace App\Support\Geo\Console;

use App\Support\Geo\GeoService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tries to match existing free-text city values with the geo list and fills `city_id` (and, when asked, an empty
 * country column). NEVER deletes and NEVER changes the existing text columns. Dry run by default.
 *
 * Run it with the migration/owner DB role when the table has row level security (tenant tables), otherwise it only sees
 * rows of the tenant in context.
 */
class GeoBackfillCommand extends Command
{
    protected $signature = 'geo:backfill
        {table : Table to backfill}
        {--city-column=city : Free text city column}
        {--city-id-column=city_id : Column that receives geo_cities.id}
        {--country-column= : Column holding a 2-letter country code used to narrow the match (optional)}
        {--default-country= : Country assumed when the row has none (e.g. BA)}
        {--apply : Write city_id (default is a dry run)}
        {--report= : Write unmatched/ambiguous values to this CSV file}';

    protected $description = 'Match free-text cities of a table with the geo list and fill city_id (dry run unless --apply)';

    public function handle(GeoService $geo): int
    {
        $table = (string) $this->argument('table');
        $cityCol = (string) $this->option('city-column');
        $idCol = (string) $this->option('city-id-column');
        $countryCol = $this->option('country-column') ?: null;

        foreach (array_filter([$cityCol, $idCol, $countryCol]) as $col) {
            if (! Schema::hasColumn($table, $col)) {
                $this->error("Column {$table}.{$col} does not exist.");

                return self::FAILURE;
            }
        }

        $query = DB::table($table)->whereNotNull($cityCol)->where($cityCol, '!=', '')->whereNull($idCol)
            ->select($cityCol.' as city', DB::raw($countryCol ? "{$countryCol} as country" : 'null as country'), DB::raw('count(*) as n'))
            ->groupBy($cityCol, ...($countryCol ? [$countryCol] : []));

        $matched = $ambiguous = $unmatched = 0;
        $rowsMatched = $rowsUnmatched = 0;
        $report = [];
        $apply = (bool) $this->option('apply');

        foreach ($query->get() as $row) {
            $country = $this->normalizeCountry($row->country) ?? ($this->option('default-country') ?: null);
            $candidates = $geo->candidates((string) $row->city, $country);
            if (count($candidates) === 1) {
                $matched++;
                $rowsMatched += $row->n;
                if ($apply) {
                    $update = DB::table($table)->where($cityCol, $row->city)->whereNull($idCol);
                    if ($countryCol) {
                        $row->country === null ? $update->whereNull($countryCol) : $update->where($countryCol, $row->country);
                    }
                    $update->update([$idCol => $candidates[0]->id]);
                }

                continue;
            }
            $rowsUnmatched += $row->n;
            if ($candidates === []) {
                $unmatched++;
                $report[] = [$row->city, $row->country, $row->n, 'unmatched', ''];
            } else {
                $ambiguous++;
                $report[] = [$row->city, $row->country, $row->n, 'ambiguous', implode(' | ', array_map(fn ($c) => $c->name.' ('.$c->country_code.($c->area_code ? '/'.$c->area_code : '').')', $candidates))];
            }
        }

        $this->line(($apply ? 'APPLIED' : 'DRY RUN').": distinct values matched {$matched}, ambiguous {$ambiguous}, unmatched {$unmatched}; rows matched {$rowsMatched}, rows left without city_id {$rowsUnmatched}.");
        usort($report, fn ($a, $b) => $b[2] <=> $a[2]);
        if ($report !== []) {
            $this->table(['value', 'country', 'rows', 'result', 'candidates'], array_slice($report, 0, 25));
        }
        if ($path = $this->option('report')) {
            $fh = fopen((string) $path, 'w');
            if ($fh !== false) {
                fputcsv($fh, ['value', 'country', 'rows', 'result', 'candidates'], ',', '"', '\\');
                foreach ($report as $r) {
                    fputcsv($fh, $r, ',', '"', '\\');
                }
                fclose($fh);
                $this->line("Report written to {$path}");
            }
        }

        return self::SUCCESS;
    }

    private function normalizeCountry(mixed $value): ?string
    {
        $v = strtoupper(trim((string) $value));
        $map = ['BIH' => 'BA', 'SRB' => 'RS', 'HRV' => 'HR', 'SVN' => 'SI', 'MNE' => 'ME', 'MKD' => 'MK', 'XKX' => 'RS', 'XK' => 'RS'];
        $v = $map[$v] ?? $v;

        return strlen($v) === 2 ? $v : null;
    }
}
