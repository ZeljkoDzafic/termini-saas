<?php

declare(strict_types=1);

namespace Tests\Feature\Scheduling;

use App\Domain\Scheduling\GroupSessionFullException;
use App\Domain\Scheduling\GroupSessionService;
use App\Models\Appointment;
use App\Models\AppointmentAttendee;
use App\Models\PatientIdentity;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Availability\Support\BookingFixtures;
use Tests\TestCase;

/**
 * ADR T-0001 korak 4, race test kapaciteta sa DVIJE stvarne konekcije (bez DatabaseTransactions, jer drugi proces mora
 * vidjeti komitovane podatke): drugi OS proces drzi zakljucan red sesije i upisuje posljednje slobodno mjesto; glavni
 * proces mora cekati njegov commit i tek tada dobiti GroupSessionFullException. Bez zakljucavanja bi oba prosla
 * provjeru "ima mjesta" i sesija bi presla kapacitet.
 */
final class GroupSessionConcurrencyTest extends TestCase
{
    use BookingFixtures;

    /** @var list<string> */
    private array $organizationIds = [];

    /** @var list<string> */
    private array $patientIds = [];

    protected function tearDown(): void
    {
        foreach ($this->organizationIds as $id) {
            DB::delete('DELETE FROM appointment_attendees WHERE organization_id = ?', [$id]);
            DB::delete('DELETE FROM appointment_resources WHERE appointment_id IN (SELECT id FROM appointments WHERE organization_id = ?)', [$id]);
            DB::delete('DELETE FROM provider_busy_intervals WHERE appointment_id IN (SELECT id FROM appointments WHERE organization_id = ?)', [$id]);
            DB::delete('DELETE FROM appointments WHERE organization_id = ?', [$id]);
            DB::delete('DELETE FROM engagement_schedules WHERE organization_id = ?', [$id]);
            DB::delete('DELETE FROM provider_engagements WHERE organization_id = ?', [$id]);
            DB::delete('DELETE FROM resources WHERE organization_id = ?', [$id]);
            DB::delete('DELETE FROM services WHERE organization_id = ?', [$id]);
            DB::delete('DELETE FROM location_opening_hours WHERE organization_id = ?', [$id]);
            DB::delete('DELETE FROM locations WHERE organization_id = ?', [$id]);
            DB::delete('DELETE FROM organizations WHERE id = ?', [$id]);
        }

        foreach ($this->patientIds as $id) {
            DB::delete('DELETE FROM patient_identities WHERE id = ?', [$id]);
        }

        $this->organizationIds = [];
        $this->patientIds = [];

        parent::tearDown();
    }

    private function patient(): PatientIdentity
    {
        $patient = PatientIdentity::create([]);
        $this->patientIds[] = $patient->id;

        return $patient;
    }

    public function test_last_seat_taken_by_a_concurrent_transaction_makes_the_second_join_fail_after_waiting_for_the_lock(): void
    {
        $organization = $this->makeOrganization();
        $this->organizationIds[] = $organization->id;
        $location = $this->makeLocation($organization);
        app(TenantContext::class)->set($organization->id);

        $this->makeOpeningHours($location, weekday: 1, opensAt: '08:00:00', closesAt: '18:00:00');
        $engagement = $this->makeEngagement($this->makeProvider(), $organization, $location);
        $this->makeEngagementSchedule($engagement, $location, weekday: 1, startsAt: '08:00:00', endsAt: '18:00:00');
        $this->makeChair($organization, $location);
        $yoga = $this->makeService($organization, ['name' => 'Joga', 'duration_min' => 60, 'group_capacity' => 2]);

        $start = CarbonImmutable::parse('2026-06-01 10:00:00', 'Europe/Sarajevo');
        $end = $start->addHour();
        $group = app(GroupSessionService::class);

        // Prvo mjesto (komitovano): ovim nastaje sesija.
        $session = $group->join($yoga, $location, $engagement, $start, $end, $this->patient()->id);
        $this->assertSame(1, $group->taken($session));

        $racer = $this->patient();
        $latecomer = $this->patient();

        $readyFile = tempnam(sys_get_temp_dir(), 'grp_ready_');
        unlink($readyFile);

        /** @var array{host: string, port: int|string, database: string, username: string, password: string} $dbConfig */
        $dbConfig = config('database.connections.pgsql');
        $holdSeconds = 1.5;
        $payload = json_encode([
            'host' => $dbConfig['host'],
            'port' => $dbConfig['port'],
            'database' => $dbConfig['database'],
            'username' => $dbConfig['username'],
            'password' => $dbConfig['password'],
            'appointment_id' => $session->id,
            'organization_id' => $organization->id,
            'patient_identity_id' => $racer->id,
            'ready_file' => $readyFile,
            'hold_seconds' => $holdSeconds,
        ], JSON_THROW_ON_ERROR);

        $process = proc_open(['php', __DIR__.'/Support/GroupSeatWorker.php', $payload], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $this->assertIsResource($process);

        try {
            $deadline = microtime(true) + 5.0;
            while (! file_exists($readyFile)) {
                if (microtime(true) > $deadline) {
                    $this->fail('Worker proces nije signalizirao spremnost u ocekivanom roku.');
                }
                usleep(20_000);
            }

            $began = microtime(true);
            $thrown = null;

            try {
                $group->join($yoga, $location, $engagement, $start, $end, $latecomer->id);
            } catch (GroupSessionFullException $e) {
                $thrown = $e;
            }

            $waited = microtime(true) - $began;

            $this->assertNotNull($thrown, 'Posljednje mjesto je zauzeo konkurentni proces: drugi join mora pasti sa GroupSessionFullException.');
            $this->assertGreaterThan(0.5, $waited, 'join mora cekati commit konkurentne transakcije (zakljucan red sesije), ne proci odmah.');
        } finally {
            foreach ($pipes as $pipe) {
                if (is_resource($pipe)) {
                    stream_get_contents($pipe);
                    fclose($pipe);
                }
            }
            proc_close($process);
            if (file_exists($readyFile)) {
                unlink($readyFile);
            }
        }

        $this->assertSame(2, AppointmentAttendee::query()->where('appointment_id', $session->id)->where('status', '<>', AppointmentAttendee::CANCELLED)->count(), 'kapacitet nije prekoracen');
        $this->assertSame(1, Appointment::query()->where('service_id', $yoga->id)->count());
        $this->assertSame(0, AppointmentAttendee::query()->where('patient_identity_id', $latecomer->id)->count());
    }
}
