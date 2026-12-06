<?php

declare(strict_types=1);

namespace Tests\Feature\Directory;

use App\Domain\Directory\Search\Coordinates;
use App\Domain\Directory\Search\DirectoryCache;
use App\Domain\Directory\Search\LocationOpeningHoursOpenNowResolver;
use App\Domain\Directory\Search\PracticeSearchQuery;
use App\Domain\Directory\Search\PracticeSearchService;
use App\Models\Location;
use App\Models\LocationOpeningHour;
use App\Models\Organization;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Negativni testovi iz docs/TESTING.md "Privatnost — negativni testovi" i ADR-0009: koordinate
 * koje klijent posalje u geo pretrazi se NIKAD ne persistuju, ne loguju, niti ulaze u kes kljuc
 * u sirovom (tacnom) obliku.
 */
final class CoordinatePrivacyTest extends TestCase
{
    use DatabaseTransactions;

    // Namjerno neobicne, lako prepoznatljive vrijednosti da se svaki eventualni "curenje" lako
    // uoci pretragom podstringa kroz cijelu bazu/log.
    private const float CLIENT_LAT = 44.198765;

    private const float CLIENT_LNG = 17.876543;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
    }

    public function test_client_coordinates_are_not_persisted_in_any_table(): void
    {
        $this->runSearchWithClientCoordinates();

        $latNeedle = (string) self::CLIENT_LAT;
        $lngNeedle = (string) self::CLIENT_LNG;

        /** @var list<string> $tables */
        $tables = DB::table('information_schema.tables')
            ->where('table_schema', 'public')
            ->where('table_type', 'BASE TABLE')
            ->pluck('table_name')
            ->all();

        $this->assertNotEmpty($tables, 'information_schema nije vratio nijednu tabelu — provjeri konekciju.');
        $this->assertContains('emergency_routing_logs', $tables);
        $this->assertContains('access_audit_logs', $tables);

        foreach ($tables as $table) {
            $identifier = '"'.str_replace('"', '""', $table).'"';

            $found = DB::table($table)
                ->whereRaw("to_jsonb({$identifier}.*)::text ILIKE ?", ['%'.$latNeedle.'%'])
                ->orWhereRaw("to_jsonb({$identifier}.*)::text ILIKE ?", ['%'.$lngNeedle.'%'])
                ->exists();

            $this->assertFalse($found, "Koordinate poslane klijentom su pronadjene u tabeli \"{$table}\" — ADR-0009 zabranjuje persistovanje.");
        }
    }

    public function test_client_coordinates_are_not_written_to_application_log_file(): void
    {
        $logPath = storage_path('logs/laravel.log');
        $sizeBefore = is_file($logPath) ? filesize($logPath) : 0;

        $this->runSearchWithClientCoordinates();

        if (! is_file($logPath)) {
            // Log fajl ne postoji — nista nije zapisano, sto je ocekivano ponasanje. Nema sta
            // provjeriti, ali PHPUnit test i dalje mora registrovati bar jednu provjeru.
            $this->addToAssertionCount(1);

            return;
        }

        $handle = fopen($logPath, 'rb');
        $this->assertNotFalse($handle);
        fseek($handle, $sizeBefore !== false ? $sizeBefore : 0);
        $newContent = stream_get_contents($handle);
        fclose($handle);

        if ($newContent === false) {
            $newContent = '';
        }

        $this->assertStringNotContainsString((string) self::CLIENT_LAT, $newContent, 'Koordinata klijenta se pojavila u novo-upisanom dijelu aplikacionog loga.');
        $this->assertStringNotContainsString((string) self::CLIENT_LNG, $newContent, 'Koordinata klijenta se pojavila u novo-upisanom dijelu aplikacionog loga.');
    }

    public function test_cache_key_does_not_contain_exact_client_coordinates(): void
    {
        $query = new PracticeSearchQuery(coordinates: new Coordinates(self::CLIENT_LAT, self::CLIENT_LNG));

        $key = (new DirectoryCache)->key($query);

        $this->assertStringNotContainsString((string) self::CLIENT_LAT, $key, 'Kes kljuc ne smije sadrzavati tacnu (neuzaokruzenu) koordinatu klijenta (ARCHITECTURE.md).');
        $this->assertStringNotContainsString((string) self::CLIENT_LNG, $key, 'Kes kljuc ne smije sadrzavati tacnu (neuzaokruzenu) koordinatu klijenta (ARCHITECTURE.md).');

        // Dvije bliske tacke (razlika u 4. decimali) moraju pasti u istu geo-celiju kljuca —
        // dokaz da je kljuc zaista zaokruzen na celiju, ne na (skoro) tacnu koordinatu.
        $nearbyQuery = new PracticeSearchQuery(coordinates: new Coordinates(self::CLIENT_LAT + 0.0001, self::CLIENT_LNG - 0.0001));
        $nearbyKey = (new DirectoryCache)->key($nearbyQuery);

        $this->assertSame($key, $nearbyKey, 'Dvije tacke unutar iste zaokruzene geo-celije moraju dati identican kes kljuc.');
    }

    private function runSearchWithClientCoordinates(): void
    {
        $organization = Organization::create([
            'legal_name' => 'Ordinacija Privatnost d.o.o.',
            'public_name' => 'Ordinacija Privatnost',
            'country_code' => 'BA',
        ]);

        $location = Location::create([
            'organization_id' => $organization->id,
            'name' => 'Ordinacija Privatnost',
            'city' => 'Banja Luka',
            'street' => 'Test ulica 5',
            'timezone' => 'Europe/Sarajevo',
            'latitude' => 44.7722,
            'longitude' => 17.1910,
            'geocode_status' => 'geocoded',
            'geocoded_at' => now(),
            'public_listed' => true,
        ]);

        for ($weekday = 0; $weekday <= 6; $weekday++) {
            LocationOpeningHour::create([
                'organization_id' => $organization->id,
                'location_id' => $location->id,
                'weekday' => $weekday,
                'opens_at' => '00:00:00',
                'closes_at' => '23:59:00',
            ]);
        }

        $service = new PracticeSearchService(new LocationOpeningHoursOpenNowResolver, new DirectoryCache);

        $service->search(new PracticeSearchQuery(
            coordinates: new Coordinates(self::CLIENT_LAT, self::CLIENT_LNG),
            radiusKm: 100,
        ));
    }
}
