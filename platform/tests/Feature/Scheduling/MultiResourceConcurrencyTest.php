<?php

declare(strict_types=1);

namespace Tests\Feature\Scheduling;

use App\Domain\Availability\ResourceAvailabilityResolver;
use App\Domain\Scheduling\BookingService;
use App\Domain\Scheduling\SlotNoLongerAvailableException;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentResource;
use App\Support\Database\Values\TimeRange;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Availability\Support\BookingFixtures;
use Tests\TestCase;

/**
 * ADR T-0001 korak 2, trka: usluga koja trazi DVA resursa istovremeno, dok drugi proces (stvarna odvojena konekcija,
 * nekomitovana transakcija) drzi JEDAN od ta dva resursa u istom terminu. Potvrda mora pasti sa
 * SlotNoLongerAvailableException zbog `EXCLUDE USING gist` (23P01), a rezervacija drugog resursa iz iste transakcije se ponistava:
 * nema djelimicnog termina. Isti mehanizam kao BookingConcurrencyTest (ResourceHoldWorker), bez DatabaseTransactions.
 */
final class MultiResourceConcurrencyTest extends TestCase
{
    use BookingFixtures;

    /** @var list<string> */
    private array $createdOrganizationIds = [];

    protected function tearDown(): void
    {
        foreach ($this->createdOrganizationIds as $organizationId) {
            DB::delete('DELETE FROM appointment_resources WHERE appointment_id IN (SELECT id FROM appointments WHERE organization_id = ?)', [$organizationId]);
            DB::delete('DELETE FROM provider_busy_intervals WHERE appointment_id IN (SELECT id FROM appointments WHERE organization_id = ?)', [$organizationId]);
            DB::delete('DELETE FROM appointments WHERE organization_id = ?', [$organizationId]);
            DB::delete('DELETE FROM engagement_schedules WHERE organization_id = ?', [$organizationId]);
            DB::delete('DELETE FROM provider_engagements WHERE organization_id = ?', [$organizationId]);
            DB::delete('DELETE FROM resources WHERE organization_id = ?', [$organizationId]);
            DB::delete('DELETE FROM services WHERE organization_id = ?', [$organizationId]);
            DB::delete('DELETE FROM location_opening_hours WHERE organization_id = ?', [$organizationId]);
            DB::delete('DELETE FROM locations WHERE organization_id = ?', [$organizationId]);
            DB::delete('DELETE FROM organizations WHERE id = ?', [$organizationId]);
        }

        $this->createdOrganizationIds = [];

        parent::tearDown();
    }

    public function test_pair_booking_fails_atomically_when_a_concurrent_transaction_takes_one_of_the_two_resources(): void
    {
        $organization = $this->makeOrganization();
        $this->createdOrganizationIds[] = $organization->id;

        $location = $this->makeLocation($organization);
        app(TenantContext::class)->set($organization->id);

        $this->makeOpeningHours($location, weekday: 1, opensAt: '08:00:00', closesAt: '18:00:00');
        $provider = $this->makeProvider();
        $engagement = $this->makeEngagement($provider, $organization, $location);
        $this->makeEngagementSchedule($engagement, $location, weekday: 1, startsAt: '08:00:00', endsAt: '18:00:00');
        $first = $this->makeChair($organization, $location);
        $second = $this->makeChair($organization, $location);
        $service = $this->makeService($organization, ['resource_quantity' => 2]);

        $slotStart = CarbonImmutable::parse('2026-06-01 10:00:00', 'Europe/Sarajevo');
        $slotEnd = $slotStart->addMinutes(30);

        $workerAppointment = Appointment::create([
            'organization_id' => $organization->id,
            'location_id' => $location->id,
            'slot' => new TimeRange($slotStart, $slotEnd),
            'status' => AppointmentStatus::Held,
        ]);

        $readyFile = tempnam(sys_get_temp_dir(), 'dh_ready_');
        unlink($readyFile);

        /** @var array{host: string, port: int|string, database: string, username: string, password: string} $dbConfig */
        $dbConfig = config('database.connections.pgsql');
        $payload = json_encode([
            'host' => $dbConfig['host'],
            'port' => $dbConfig['port'],
            'database' => $dbConfig['database'],
            'username' => $dbConfig['username'],
            'password' => $dbConfig['password'],
            'appointment_id' => $workerAppointment->id,
            'resource_id' => $second->id,
            'slot_start' => $slotStart->toIso8601String(),
            'slot_end' => $slotEnd->toIso8601String(),
            'ready_file' => $readyFile,
            'hold_seconds' => 1.5,
        ], JSON_THROW_ON_ERROR);

        $process = proc_open(['php', __DIR__.'/Support/ResourceHoldWorker.php', $payload], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $this->assertIsResource($process);

        try {
            $deadline = microtime(true) + 5.0;
            while (! file_exists($readyFile)) {
                if (microtime(true) > $deadline) {
                    $this->fail('Worker proces nije signalizirao spremnost u ocekivanom roku.');
                }
                usleep(20_000);
            }

            $thrown = null;

            try {
                app(BookingService::class)->confirm($service, $location, $engagement, $slotStart, $slotEnd, null);
            } catch (SlotNoLongerAvailableException $e) {
                $thrown = $e;
            }

            $this->assertNotNull($thrown, 'Potvrda za dvoje mora pasti dok drugi proces drzi jedan resurs.');
            $previous = $thrown->getPrevious();
            $this->assertInstanceOf(QueryException::class, $previous);
            $this->assertContains($previous->getCode(), ['23P01', '40P01'], 'Odbijanje mora doci iz baze (exclusion/deadlock), ne samo iz aplikacione provjere.');

            $stdout = stream_get_contents($pipes[1]);
            $stderr = stream_get_contents($pipes[2]);
            $exitCode = proc_close($process);
            $process = null;
            $this->assertSame(0, $exitCode, sprintf('Worker proces mora zavrsiti uspjesno. stderr: %s', $stderr));
            $this->assertStringContainsString('committed', $stdout);

            // Sve-ili-nista: u bazi je samo workerova rezervacija drugog resursa; prvi resurs NIJE ostao rezervisan, a nije nastao ni termin za dvoje.
            $active = AppointmentResource::query()->where('active', true)->whereIn('resource_id', [$first->id, $second->id])->get();
            $this->assertCount(1, $active);
            $this->assertSame($second->id, $active->first()?->resource_id);
            $this->assertSame(0, Appointment::query()->where('service_id', $service->id)->count());

            $this->assertSame($first->id, app(ResourceAvailabilityResolver::class)->availableResourcesFor($location, 'chair', $slotStart, $slotEnd)->first()?->id, 'Prvi resurs je ostao slobodan za jednu osobu.');
        } finally {
            if (is_resource($process)) {
                proc_close($process);
            }

            if (file_exists($readyFile)) {
                unlink($readyFile);
            }
        }
    }
}
