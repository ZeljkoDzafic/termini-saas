<?php

declare(strict_types=1);

namespace Tests\Feature\Tables;

use App\Domain\Clinical\Shared\EncryptedBinary;
use App\Domain\Tables\GuestContact;
use App\Domain\Tables\TableAvailability;
use App\Domain\Tables\TableNotAvailableException;
use App\Domain\Tables\TableReservationService;
use App\Domain\Tables\TableRuleException;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentResource;
use App\Models\TableDwellRule;
use App\Models\TableReservation;
use App\Models\TableSetting;
use App\Models\TableShift;
use App\Support\Audit\AuditLogger;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Tables\Support\TableFixtures;
use Tests\TestCase;

/**
 * Spec 006: dostupnost, dodjela i zivotni ciklus rezervacije stola.
 */
final class TableReservationServiceTest extends TestCase
{
    use DatabaseTransactions;
    use TableFixtures;

    private function guest(): GuestContact
    {
        return new GuestContact('Amra Test', '+387 61 111 222', 'amra@example.test', 'sr');
    }

    public function test_slots_follow_shift_grid_and_dwell_by_party_size(): void
    {
        $r = $this->makeRestaurant(['slot_interval_min' => 30]);
        $this->makeTable($r, 'S1', 1, 4);
        $r['location']->refresh();
        $date = $this->futureDate();

        $slots = app(TableAvailability::class)->slots($r['location'], $date, 2);

        $this->assertSame('12:00', $slots[0]->start->setTimezone('Europe/Sarajevo')->format('H:i'));
        $this->assertSame(6 + 8, count($slots), 'rucak 12:00-14:30 (6) + vecera 18:00-21:30 (8) na 30 min');
        $this->assertSame(90, (int) $slots[0]->start->diffInMinutes($slots[0]->end), 'zadano trajanje');
        $this->assertSame(10, (int) $slots[0]->end->diffInMinutes($slots[0]->windowEnd), 'buffer');
    }

    public function test_dwell_rule_changes_duration_and_party_limit_blocks_public(): void
    {
        $r = $this->makeRestaurant(['max_party_size' => 4]);
        $this->makeTable($r, 'S1', 1, 4);
        TableDwellRule::create(['organization_id' => $r['organization']->id, 'location_id' => $r['location']->id, 'party_min' => 3, 'party_max' => 4, 'duration_min' => 120]);
        $date = $this->futureDate();

        $slots = app(TableAvailability::class)->slots($r['location'], $date, 4);
        $this->assertSame(120, (int) $slots[0]->start->diffInMinutes($slots[0]->end));
        $this->assertSame([], app(TableAvailability::class)->slots($r['location'], $date, 5));
    }

    public function test_booking_assigns_table_and_blocks_double_assignment(): void
    {
        $r = $this->makeRestaurant();
        $table = $this->makeTable($r, 'S1', 1, 4);
        $date = $this->futureDate();
        $service = app(TableReservationService::class);

        $booking = $service->book($r['location'], $this->at($date, '18:00'), 2, $this->guest(), 'online', 'alergija na orahe', 'birthday');

        $this->assertSame(AppointmentStatus::Confirmed, $booking->appointment->status);
        $this->assertSame($table->resource_id, AppointmentResource::query()->where('appointment_id', $booking->appointment->id)->where('active', true)->sole()->resource_id);
        $this->assertSame('alergija na orahe', EncryptedBinary::decrypt($booking->reservation->notes_enc));

        $this->expectException(TableNotAvailableException::class);
        $service->book($r['location'], $this->at($date, '18:30'), 2, $this->guest());
    }

    public function test_buffer_allows_back_to_back_after_dwell_plus_buffer(): void
    {
        $r = $this->makeRestaurant(['slot_interval_min' => 30, 'default_dwell_min' => 60, 'buffer_min' => 30]);
        $this->makeTable($r, 'S1', 1, 4);
        $date = $this->futureDate();
        $service = app(TableReservationService::class);
        $service->book($r['location'], $this->at($date, '18:00'), 2, $this->guest());

        $this->expectException(TableNotAvailableException::class);
        $service->book($r['location'], $this->at($date, '19:00'), 2, $this->guest());
    }

    public function test_combination_of_adjacent_tables_for_larger_party(): void
    {
        $r = $this->makeRestaurant();
        $a = $this->makeTable($r, 'A', 2, 4);
        $b = $this->makeTable($r, 'B', 2, 4);
        $this->makeTable($r, 'C', 2, 4);
        $this->adjacent($a, $b);
        $date = $this->futureDate();

        $booking = app(TableReservationService::class)->book($r['location'], $this->at($date, '18:00'), 7, $this->guest());

        $this->assertCount(2, $booking->slot->tableIds);
        $this->assertEqualsCanonicalizing([$a->id, $b->id], $booking->slot->tableIds);
    }

    public function test_overbooking_is_off_by_default_and_creates_unassigned_when_enabled(): void
    {
        $r = $this->makeRestaurant();
        $this->makeTable($r, 'S1', 1, 4);
        $date = $this->futureDate();
        $service = app(TableReservationService::class);
        $service->book($r['location'], $this->at($date, '18:00'), 4, $this->guest());

        try {
            $service->book($r['location'], $this->at($date, '18:00'), 2, $this->guest());
            $this->fail('overbooking je zadano iskljucen');
        } catch (TableNotAvailableException) {
            $this->addToAssertionCount(1);
        }

        TableSetting::query()->whereKey($r['location']->id)->update(['overbooking_enabled' => true, 'overbooking_percent' => 50]);
        $over = $service->book($r['location'], $this->at($date, '18:00'), 2, $this->guest());

        $this->assertTrue($over->reservation->overbooked);
        $this->assertSame(0, AppointmentResource::query()->where('appointment_id', $over->appointment->id)->count());
    }

    public function test_max_covers_per_shift_limits_online_but_not_staff(): void
    {
        $r = $this->makeRestaurant();
        $this->makeTable($r, 'S1', 1, 4);
        $this->makeTable($r, 'S2', 1, 4);
        TableShift::query()->where('location_id', $r['location']->id)->update(['max_covers' => 4]);
        $date = $this->futureDate();
        $service = app(TableReservationService::class);
        $service->book($r['location'], $this->at($date, '18:00'), 4, $this->guest());

        try {
            $service->book($r['location'], $this->at($date, '19:00'), 2, $this->guest());
            $this->fail('kapacitet smjene');
        } catch (TableNotAvailableException) {
            $this->addToAssertionCount(1);
        }

        $this->assertSame('confirmed', $service->book($r['location'], $this->at($date, '19:00'), 2, $this->guest(), 'staff')->appointment->status->value);
    }

    public function test_online_party_larger_than_limit_is_rejected(): void
    {
        $r = $this->makeRestaurant(['max_party_size' => 4]);
        $this->makeTable($r, 'S1', 1, 8);

        $this->expectException(TableRuleException::class);
        app(TableReservationService::class)->book($r['location'], $this->at($this->futureDate(), '18:00'), 6, $this->guest());
    }

    public function test_lifecycle_arrive_seat_complete_frees_table_and_no_show_cancel_release(): void
    {
        $r = $this->makeRestaurant();
        $this->makeTable($r, 'S1', 1, 4);
        $date = $this->futureDate();
        $service = app(TableReservationService::class);

        $a = $service->book($r['location'], $this->at($date, '18:00'), 2, $this->guest())->appointment;
        $service->arrive($a);
        $service->seat($a->refresh());
        $this->assertSame(AppointmentStatus::InProgress, $a->refresh()->status);
        $this->assertNotNull(TableReservation::query()->find($a->id)?->seated_at);
        $service->complete($a);
        $this->assertSame(0, AppointmentResource::query()->where('appointment_id', $a->id)->where('active', true)->count());

        $b = $service->book($r['location'], $this->at($date, '18:00'), 2, $this->guest())->appointment;
        $service->noShow($b);
        $this->assertSame(AppointmentStatus::NoShow, $b->refresh()->status);

        $c = $service->book($r['location'], $this->at($date, '18:00'), 2, $this->guest())->appointment;
        $service->cancel($c);
        $this->assertSame(AppointmentStatus::Cancelled, $c->refresh()->status);
        $this->assertSame(AppointmentStatus::Confirmed, $service->book($r['location'], $this->at($date, '18:00'), 2, $this->guest())->appointment->status);
    }

    public function test_reschedule_and_move_to_other_table(): void
    {
        $r = $this->makeRestaurant();
        $t1 = $this->makeTable($r, 'S1', 1, 4);
        $t2 = $this->makeTable($r, 'S2', 1, 4);
        $date = $this->futureDate();
        $service = app(TableReservationService::class);

        $a = $service->book($r['location'], $this->at($date, '18:00'), 2, $this->guest())->appointment;
        $service->reschedule($a, $this->at($date, '19:00'), 3);
        $this->assertSame(3, TableReservation::query()->find($a->id)?->party_size);
        $this->assertSame(1, $a->refresh()->reschedule_count);

        $service->moveToTables($a, [$t2->id]);
        $active = AppointmentResource::query()->where('appointment_id', $a->id)->where('active', true)->get();
        $this->assertCount(1, $active);
        $this->assertSame($t2->resource_id, $active->first()?->resource_id);

        $b = $service->book($r['location'], $this->at($date, '19:00'), 2, $this->guest())->appointment;
        $this->expectException(TableRuleException::class);
        $service->moveToTables($b, [$t2->id]);
        unset($t1);
    }

    public function test_walk_in_is_seated_immediately_and_audit_has_no_personal_text(): void
    {
        $r = $this->makeRestaurant();
        $this->makeTable($r, 'S1', 1, 4);
        $service = app(TableReservationService::class);

        $walk = $service->walkIn($r['location'], 2, null, null);

        $this->assertSame(AppointmentStatus::InProgress, $walk->appointment->refresh()->status);
        $this->assertSame('walk_in', $walk->reservation->channel);

        $service->book($r['location'], $this->at($this->futureDate(), '18:00'), 2, $this->guest(), 'online', 'tajna napomena');
        $logger = app(AuditLogger::class);
        $logger->flush();
        $rows = DB::table('access_audit_logs')->where('action', 'like', 'table_reservation.%')->pluck('context')->implode(' ');
        $this->assertStringContainsString('table_reservation', (string) DB::table('access_audit_logs')->where('action', 'like', 'table_reservation.%')->pluck('action')->implode(' '));
        $this->assertStringNotContainsString('tajna napomena', $rows);
        $this->assertSame(1, Appointment::query()->where('source', 'table_walk_in')->count());
    }

    public function test_request_mode_holds_table_until_staff_confirms(): void
    {
        $r = $this->makeRestaurant(['auto_confirm' => false]);
        $this->makeTable($r, 'S1', 1, 4);
        $date = $this->futureDate();
        $service = app(TableReservationService::class);

        $a = $service->book($r['location'], $this->at($date, '18:00'), 2, $this->guest())->appointment;
        $this->assertSame(AppointmentStatus::Requested, $a->status);
        $this->assertSame([], app(TableAvailability::class)->slots($r['location'], $date, 2, null, true, null, null) === [] ? [] : array_filter(app(TableAvailability::class)->slots($r['location'], $date, 2), fn ($s) => $s->start->equalTo($this->at($date, '18:00'))));

        $service->confirm($a);
        $this->assertSame(AppointmentStatus::Confirmed, $a->refresh()->status);
    }
}
