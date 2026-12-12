<?php

declare(strict_types=1);

namespace Tests\Feature\Tables;

use App\Domain\Tables\GuestContact;
use App\Domain\Tables\TableNotAvailableException;
use App\Domain\Tables\TableReservationService;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentResource;
use App\Support\Database\Values\TimeRange;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Tables\Support\TableFixtures;
use Tests\TestCase;

/**
 * Spec 006, trka: druga STVARNA konekcija (odvojen proces, nekomitovana transakcija) drzi isti sto u istom terminu. Rezervacija mora pasti
 * (TableNotAvailableException) i ne smije ostati dvostruka dodjela; isti mehanizam kao BookingConcurrencyTest, bez DatabaseTransactions.
 */
final class TableConcurrencyTest extends TestCase
{
    use TableFixtures;

    /** @var list<string> */
    private array $orgs = [];

    protected function tearDown(): void
    {
        foreach ($this->orgs as $id) {
            DB::delete('DELETE FROM appointment_resources WHERE appointment_id IN (SELECT id FROM appointments WHERE organization_id = ?)', [$id]);
            foreach (['table_reservations', 'appointments', 'table_shifts', 'table_adjacencies', 'dining_tables', 'dining_areas', 'table_settings', 'patient_identities_dummy'] as $t) {
                if ($t !== 'patient_identities_dummy') {
                    DB::delete("DELETE FROM {$t} WHERE ".($t === 'table_adjacencies' ? 'organization_id' : 'organization_id').' = ?', [$id]);
                }
            }
            DB::delete('DELETE FROM resources WHERE organization_id = ?', [$id]);
            DB::delete('DELETE FROM practice_relationships WHERE organization_id = ?', [$id]);
            DB::delete('DELETE FROM organization_patient_records WHERE organization_id = ?', [$id]);
            DB::delete('DELETE FROM locations WHERE organization_id = ?', [$id]);
            DB::delete('DELETE FROM organization_memberships WHERE organization_id = ?', [$id]);
            DB::delete('DELETE FROM organizations WHERE id = ?', [$id]);
        }

        parent::tearDown();
    }

    public function test_concurrent_connection_holding_the_table_makes_booking_fail_without_double_assignment(): void
    {
        $r = $this->makeRestaurant();
        $this->orgs[] = $r['organization']->id;
        $table = $this->makeTable($r, 'S1', 1, 4);
        $date = $this->futureDate();
        $start = $this->at($date, '18:00');

        $held = Appointment::create([
            'organization_id' => $r['organization']->id,
            'location_id' => $r['location']->id,
            'slot' => new TimeRange($start, $start->addMinutes(90)),
            'status' => AppointmentStatus::Held,
        ]);
        $ready = tempnam(sys_get_temp_dir(), 'tb_ready_');
        unlink($ready);

        /** @var array{host: string, port: int|string, database: string, username: string, password: string} $db */
        $db = config('database.connections.pgsql');
        $payload = json_encode([
            ...$db,
            'appointment_id' => $held->id,
            'resource_id' => $table->resource_id,
            'slot_start' => $start->toIso8601String(),
            'slot_end' => $start->addMinutes(100)->toIso8601String(),
            'ready_file' => $ready,
            'hold_seconds' => 1.5,
        ], JSON_THROW_ON_ERROR);

        $process = proc_open(['php', dirname(__DIR__).'/Scheduling/Support/ResourceHoldWorker.php', $payload], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $this->assertIsResource($process);

        try {
            $deadline = microtime(true) + 5.0;
            while (! file_exists($ready)) {
                $this->assertLessThan($deadline, microtime(true), 'worker nije spreman');
                usleep(20_000);
            }

            $thrown = null;

            try {
                app(TableReservationService::class)->book($r['location'], $start, 2, new GuestContact('Test Gost', '+38761111222'));
            } catch (TableNotAvailableException $e) {
                $thrown = $e;
            }

            $this->assertNotNull($thrown, 'rezervacija mora pasti dok druga konekcija drzi sto');
            stream_get_contents($pipes[1]);
            $this->assertSame(0, proc_close($process));
            $process = null;

            $active = AppointmentResource::query()->where('resource_id', $table->resource_id)->where('active', true)->get();
            $this->assertCount(1, $active, 'samo workerova dodjela; nema dvostruke');
            $this->assertSame($held->id, $active->first()?->appointment_id);
        } finally {
            if (is_resource($process)) {
                proc_close($process);
            }
            @unlink($ready);
        }
    }
}
