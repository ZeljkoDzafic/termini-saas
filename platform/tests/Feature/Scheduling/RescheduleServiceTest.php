<?php

declare(strict_types=1);

namespace Tests\Feature\Scheduling;

use App\Domain\Scheduling\AppointmentCannotBeRescheduledException;
use App\Domain\Scheduling\CancellationService;
use App\Domain\Scheduling\RescheduleService;
use App\Domain\Scheduling\SlotNoLongerAvailableException;
use App\Filament\Practice\Pages\Calendar;
use App\Models\AppointmentResource;
use App\Models\ProviderBusyInterval;
use App\Support\Audit\AuditLogger;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Feature\Filament\Support\PracticeSchedulingFixtures;
use Tests\TestCase;

/**
 * Spec 002 PX-24 / ADR-0019 — premjestanje termina je atomsko: ili uspije, ili ostaje staro.
 */
final class RescheduleServiceTest extends TestCase
{
    use DatabaseTransactions;
    use PracticeSchedulingFixtures;

    public function test_moves_same_row_with_fresh_reservations_and_audit(): void
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);
        $appointment = $this->bookFor($practice, $this->makePatient($practice['organization'], 'Premjesti'), $this->tomorrowAt('10:00'));
        $appointment->forceFill(['patient_confirmed_at' => now()])->save();

        $moved = app(RescheduleService::class)->reschedule($appointment, $this->tomorrowAt('13:00'));

        $this->assertSame($appointment->id, $moved->id);
        $this->assertTrue($moved->slot->start?->equalTo($this->tomorrowAt('13:00')));
        $this->assertNull($moved->patient_confirmed_at);
        $this->assertSame(1, ProviderBusyInterval::query()->where('appointment_id', $appointment->id)->where('active', true)->count());
        $this->assertSame(1, AppointmentResource::query()->where('appointment_id', $appointment->id)->where('active', true)->count());

        app(AuditLogger::class)->flush();
        $this->assertTrue(DB::table('access_audit_logs')->where('action', 'appointment.rescheduled')->where('resource_id', $appointment->id)->exists());
    }

    public function test_moving_onto_taken_slot_fails_and_keeps_old_reservation(): void
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);
        $mine = $this->bookFor($practice, $this->makePatient($practice['organization'], 'Moj'), $this->tomorrowAt('10:00'));
        $this->bookFor($practice, $this->makePatient($practice['organization'], 'Tudji'), $this->tomorrowAt('11:00'));

        try {
            app(RescheduleService::class)->reschedule($mine, $this->tomorrowAt('11:00'));
            $this->fail('Zauzet termin ne smije biti prihvacen.');
        } catch (SlotNoLongerAvailableException) {
        }

        $mine->refresh();
        $this->assertTrue($mine->slot->start?->equalTo($this->tomorrowAt('10:00')));
        $this->assertSame(1, AppointmentResource::query()->where('appointment_id', $mine->id)->where('active', true)->count());
    }

    public function test_cannot_move_outside_location_opening_hours(): void
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);
        $appointment = $this->bookFor($practice, $this->makePatient($practice['organization'], 'Noc'), $this->tomorrowAt('10:00'));

        try {
            app(RescheduleService::class)->reschedule($appointment, $this->tomorrowAt('03:00'));
            $this->fail('Termin u 03:00 je van radnog vremena.');
        } catch (SlotNoLongerAvailableException) {
        }

        $this->assertTrue($appointment->refresh()->slot->start?->equalTo($this->tomorrowAt('10:00')));
    }

    public function test_cancelled_or_past_appointments_cannot_be_moved(): void
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);
        $appointment = $this->bookFor($practice, $this->makePatient($practice['organization'], 'X'), $this->tomorrowAt('10:00'));

        try {
            app(RescheduleService::class)->reschedule($appointment, now()->subHour()->toImmutable());
            $this->fail('Proslost.');
        } catch (AppointmentCannotBeRescheduledException) {
        }

        app(CancellationService::class)->cancel($appointment, offerToWaitlist: false);

        $this->expectException(AppointmentCannotBeRescheduledException::class);
        app(RescheduleService::class)->reschedule($appointment, $this->tomorrowAt('12:00'));
    }

    public function test_calendar_drop_moves_appointment(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('practice'));
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);
        $start = $this->tomorrowAt('10:00');
        $appointment = $this->bookFor($practice, $this->makePatient($practice['organization'], 'Drag'), $start);
        $tz = $practice['location']->timezone;

        Livewire::test(Calendar::class, ['date' => $start->setTimezone($tz)->toDateString()])
            ->call('moveAppointment', $appointment->id, $practice['provider']->id, $this->tomorrowAt('14:30')->setTimezone($tz)->format('H:i'))
            ->assertNotified();

        $this->assertTrue($appointment->refresh()->slot->start?->equalTo($this->tomorrowAt('14:30')));
    }
}
