<?php

declare(strict_types=1);

namespace Tests\Feature\Production;

use App\Models\Location;
use App\Support\Tenancy\DisplayTimezone;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Filament\Support\Facades\FilamentTimezone;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Availability\Support\BookingFixtures;
use Tests\TestCase;

/**
 * ADR T-0006 (port dental-saas ADR-0023): aplikacija i sesija baze rade u UTC, a prikaz osoblju ide kroz zonu lokacije
 * biznisa. Ranije hardkodirano 'Europe/Sarajevo' u config/app.php je pri upisu u timestamptz kolone pomjeralo vrijeme
 * za 1-2 sata.
 */
final class TimezoneTest extends TestCase
{
    use BookingFixtures;
    use DatabaseTransactions;

    public function test_application_and_database_session_run_in_utc(): void
    {
        $this->assertSame('UTC', config('app.timezone'));
        $this->assertSame('UTC', date_default_timezone_get());
        $this->assertSame('UTC', config('database.connections.pgsql.timezone'));

        /** @var object{TimeZone: string} $row */
        $row = DB::selectOne('SHOW TIME ZONE');
        $this->assertSame('UTC', $row->TimeZone);
    }

    public function test_current_time_written_by_the_application_matches_the_database_clock(): void
    {
        // Regresija ADR-0023: sa app zonom Europe/Sarajevo i sesijom baze UTC, Carbon::now() upisan u timestamptz
        // bi odstupao od now() baze za 1-2 sata. Sada su obje UTC, pa je razlika u sekundama.
        DB::statement('CREATE TEMP TABLE tz_probe (at timestamptz NOT NULL)');
        DB::table('tz_probe')->insert(['at' => CarbonImmutable::now()]);

        /** @var object{drift: string} $row */
        $row = DB::selectOne('SELECT abs(extract(epoch FROM (now() - at))) AS drift FROM tz_probe');
        $this->assertLessThan(5.0, (float) $row->drift);
    }

    public function test_display_timezone_comes_from_the_location_of_the_business_with_a_fallback(): void
    {
        $organization = $this->makeOrganization();
        $this->makeLocation($organization, ['timezone' => 'Europe/Zagreb']);
        $tenant = app(TenantContext::class);
        $tenant->set($organization->id);

        $this->assertSame('Europe/Zagreb', (new DisplayTimezone($tenant))->resolve());
        $this->assertSame('Europe/Zagreb', FilamentTimezone::get());

        $tenant->forget();
        $this->assertSame(config('app.display_timezone'), (new DisplayTimezone($tenant))->resolve(), 'bez konteksta biznisa: rezerva iz konfiguracije');
    }

    public function test_invalid_location_timezone_falls_back_instead_of_breaking_the_panel(): void
    {
        $organization = $this->makeOrganization();
        $location = $this->makeLocation($organization);
        $tenant = app(TenantContext::class);
        $tenant->set($organization->id);
        DB::statement('ALTER TABLE locations DISABLE TRIGGER USER');
        DB::table('locations')->where('id', $location->id)->update(['timezone' => 'Nije/Zona']);
        DB::statement('ALTER TABLE locations ENABLE TRIGGER USER');
        $this->assertSame(Location::query()->find($location->id)?->timezone, 'Nije/Zona');

        $this->assertSame(config('app.display_timezone'), (new DisplayTimezone($tenant))->resolve());
    }

    public function test_deploy_check_flags_a_non_utc_application_timezone(): void
    {
        config(['app.timezone' => 'Europe/Sarajevo']);

        $this->artisanCommand('deploy:check')
            ->expectsOutputToContain('APP_TIMEZONE je UTC i DB_TIMEZONE ista (ADR T-0006)')
            ->assertFailed();
    }
}
