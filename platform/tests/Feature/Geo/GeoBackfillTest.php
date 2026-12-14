<?php

namespace Tests\Feature\Geo;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\GeoFixture;
use Tests\TestCase;

class GeoBackfillTest extends TestCase
{
    use DatabaseTransactions;
    use GeoFixture;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config(['geo.kosovo_mode' => 'serbia']);
        $this->seedGeoFixture();
        Schema::create('geo_backfill_probe', function ($t) {
            $t->id();
            $t->string('city')->nullable();
            $t->string('country_code', 3)->nullable();
            $t->unsignedBigInteger('city_id')->nullable();
        });
        DB::table('geo_backfill_probe')->insert([
            ['city' => 'Cacak', 'country_code' => 'RS', 'city_id' => null],
            ['city' => 'ČAČAK ', 'country_code' => 'SRB', 'city_id' => null],
            ['city' => 'Сарајево', 'country_code' => 'BA', 'city_id' => null],
            ['city' => 'Vrbica', 'country_code' => 'RS', 'city_id' => null],
            ['city' => 'Nepostojeće Selo', 'country_code' => 'RS', 'city_id' => null],
            ['city' => '', 'country_code' => 'RS', 'city_id' => null],
            ['city' => 'Zagreb', 'country_code' => 'HR', 'city_id' => 777],
        ]);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('geo_backfill_probe');
        parent::tearDown();
    }

    #[Test]
    public function dry_run_changes_nothing(): void
    {
        $this->artisan('geo:backfill', ['table' => 'geo_backfill_probe', '--country-column' => 'country_code'])->assertSuccessful();

        $this->assertSame(1, DB::table('geo_backfill_probe')->whereNotNull('city_id')->count());
    }

    #[Test]
    public function apply_fills_city_id_and_reports_the_rest(): void
    {
        $report = sys_get_temp_dir().'/geo-report-'.uniqid().'.csv';
        $before = DB::table('geo_backfill_probe')->orderBy('id')->pluck('city')->all();

        $this->artisan('geo:backfill', ['table' => 'geo_backfill_probe', '--country-column' => 'country_code', '--apply' => true, '--report' => $report])
            ->expectsOutputToContain('distinct values matched 3, ambiguous 1, unmatched 1')
            ->assertSuccessful();

        $cacak = DB::table('geo_cities')->where('geonames_id', 4)->value('id');
        $rows = DB::table('geo_backfill_probe')->orderBy('id')->get();
        $this->assertSame($cacak, $rows[0]->city_id);
        $this->assertSame($cacak, $rows[1]->city_id, 'SRB normalizes to RS, trailing space/case ignored');
        $this->assertSame(DB::table('geo_cities')->where('geonames_id', 1)->value('id'), $rows[2]->city_id, 'Cyrillic');
        $this->assertNull($rows[3]->city_id, 'ambiguous (two Vrbica) is never guessed');
        $this->assertNull($rows[4]->city_id);
        $this->assertSame(777, $rows[6]->city_id, 'an existing city_id is never overwritten');
        $this->assertSame($before, DB::table('geo_backfill_probe')->orderBy('id')->pluck('city')->all(), 'the text column is never modified');
        $this->assertSame(7, DB::table('geo_backfill_probe')->count(), 'nothing deleted');

        $csv = (string) file_get_contents($report);
        unlink($report);
        $this->assertStringContainsString('Vrbica', $csv);
        $this->assertStringContainsString('ambiguous', $csv);
        $this->assertStringContainsString('Nepostojeće Selo', $csv);
    }

    #[Test]
    public function missing_column_fails_without_touching_data(): void
    {
        $this->artisan('geo:backfill', ['table' => 'geo_backfill_probe', '--city-column' => 'nope'])->assertFailed();
    }
}
