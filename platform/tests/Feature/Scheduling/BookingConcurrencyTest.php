<?php

declare(strict_types=1);

namespace Tests\Feature\Scheduling;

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
 * docs/TESTING.md "booking/resource reservation": "dva konkurentna zahtjeva za isti resurs u
 * istom intervalu ne mogu oba uspjeti (exclusion constraint pod stvarnom konkurencijom, ne samo
 * sekvencijalno)". NE koristi DatabaseTransactions (isti razlog kao
 * tests/Feature/Authorization/TenantIsolationRlsTest): stvarna konkurentnost zahtijeva da su
 * podaci VIDLJIVI drugoj, stvarno odvojenoj konekciji, sto nezavrsena PHPUnit transakcija
 * sprjecava. Podaci se commituju i rucno ciste u tearDown().
 *
 * "Druga konekcija" je tests/Feature/Scheduling/Support/ResourceHoldWorker.php — samostalan PHP
 * proces (proc_open) spojen na istu bazu preko sirovog PDO-a, koji drzi otvorenu, NEKOMITOVANU
 * transakciju nad appointment_resources dovoljno dugo da glavni proces (BookingService::confirm()
 * kroz normalnu Eloquent/pgsql konekciju) stigne pokusati INSERT nad ISTIM resursom/slotom, blokira
 * se na EXCLUDE USING gist indeksu, i nakon sto worker commituje, dobije SQLSTATE 23P01.
 */
final class BookingConcurrencyTest extends TestCase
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

    public function test_two_concurrent_confirmations_of_the_same_slot_only_one_succeeds(): void
    {
        $organization = $this->makeOrganization();
        $this->createdOrganizationIds[] = $organization->id;

        $location = $this->makeLocation($organization);
        app(TenantContext::class)->set($organization->id);

        $monday = CarbonImmutable::parse('2026-06-01 00:00:00', 'Europe/Sarajevo');
        $this->assertSame(1, $monday->dayOfWeek);

        $this->makeOpeningHours($location, weekday: 1, opensAt: '08:00:00', closesAt: '18:00:00');

        $provider = $this->makeProvider();
        $engagement = $this->makeEngagement($provider, $organization, $location);
        $this->makeEngagementSchedule($engagement, $location, weekday: 1, startsAt: '08:00:00', endsAt: '18:00:00');
        $resource = $this->makeChair($organization, $location);
        $service = $this->makeService($organization);

        $slotStart = CarbonImmutable::parse('2026-06-01 10:00:00', 'Europe/Sarajevo');
        $slotEnd = $slotStart->addMinutes(30);

        // "appointment_id" koji ce worker upisati u appointment_resources mora zadovoljiti FK —
        // kreiramo ga kao obican red (status nije bitan za ovaj test, samo postojanje).
        $workerAppointment = Appointment::create([
            'organization_id' => $organization->id,
            'location_id' => $location->id,
            'slot' => new TimeRange($slotStart, $slotEnd),
            'status' => AppointmentStatus::Held,
        ]);

        $readyFile = tempnam(sys_get_temp_dir(), 'dh_ready_');
        unlink($readyFile); // worker ga kreira - ovdje samo rezervisemo jedinstveno ime

        /** @var array{host: string, port: int|string, database: string, username: string, password: string} $dbConfig */
        $dbConfig = config('database.connections.pgsql');
        $payload = json_encode([
            'host' => $dbConfig['host'],
            'port' => $dbConfig['port'],
            'database' => $dbConfig['database'],
            'username' => $dbConfig['username'],
            'password' => $dbConfig['password'],
            'appointment_id' => $workerAppointment->id,
            'resource_id' => $resource->id,
            'slot_start' => $slotStart->toIso8601String(),
            'slot_end' => $slotEnd->toIso8601String(),
            'ready_file' => $readyFile,
            'hold_seconds' => 1.5,
        ], JSON_THROW_ON_ERROR);

        $workerScript = __DIR__.'/Support/ResourceHoldWorker.php';

        $descriptors = [1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $process = proc_open(['php', $workerScript, $payload], $descriptors, $pipes);
        $this->assertIsResource($process, 'proc_open mora uspjeti pokrenuti worker proces.');

        try {
            // Ceka da worker upise (nekomitovan) red — poll sa timeoutom da test nikad ne visi
            // beskonacno ako worker ne uspije da se poveze na bazu.
            $deadline = microtime(true) + 5.0;
            while (! file_exists($readyFile)) {
                if (microtime(true) > $deadline) {
                    $this->fail('Worker proces nije signalizirao spremnost u ocekivanom roku.');
                }
                usleep(20_000);
            }

            $bookingService = app(BookingService::class);

            $thrown = null;

            try {
                $bookingService->confirm(
                    service: $service,
                    location: $location,
                    engagement: $engagement,
                    start: $slotStart,
                    end: $slotEnd,
                    patientIdentityId: null,
                );
            } catch (SlotNoLongerAvailableException $e) {
                $thrown = $e;
            }

            $this->assertNotNull($thrown, 'Drugi (konkurentni) pokusaj potvrde MORA baciti SlotNoLongerAvailableException.');

            $previous = $thrown->getPrevious();
            $this->assertInstanceOf(QueryException::class, $previous, 'Uzrok mora biti stvarna QueryException iz baze.');
            $this->assertSame('23P01', $previous->getCode(), 'Exclusion constraint (23P01) se mora stvarno aktivirati, ne samo aplikaciona provjera.');

            // Sacekaj da worker zavrsi (commit) prije provjere finalnog stanja.
            $stdout = stream_get_contents($pipes[1]);
            $stderr = stream_get_contents($pipes[2]);
            $exitCode = proc_close($process);
            $process = null;

            $this->assertSame(0, $exitCode, sprintf('Worker proces mora zavrsiti uspjesno. stderr: %s', $stderr));
            $this->assertStringContainsString('committed', $stdout);

            // Finalno stanje: TACNO jedna aktivna rezervacija ovog resursa u ovom terminu — ona
            // koju je worker upisao (i commitovao); glavni proces nije uspio ubaciti drugu.
            $activeReservations = AppointmentResource::query()
                ->where('resource_id', $resource->id)
                ->where('active', true)
                ->get();

            $this->assertCount(1, $activeReservations);
            $onlyReservation = $activeReservations->first();
            $this->assertNotNull($onlyReservation);
            $this->assertSame($workerAppointment->id, $onlyReservation->appointment_id);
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
