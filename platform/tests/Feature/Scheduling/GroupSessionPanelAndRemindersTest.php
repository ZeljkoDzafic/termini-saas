<?php

declare(strict_types=1);

namespace Tests\Feature\Scheduling;

use App\Domain\Scheduling\AppointmentReminderService;
use App\Enums\AppointmentStatus;
use App\Filament\Practice\Resources\Appointments\Pages\ViewAppointment;
use App\Filament\Practice\Resources\Appointments\Schemas\AppointmentInfolist;
use App\Models\Appointment;
use App\Models\AppointmentAttendee;
use App\Models\NotificationLog;
use App\Support\Database\Values\TimeRange;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Feature\Filament\Support\PracticeSchedulingFixtures;
use Tests\TestCase;

/**
 * ADR T-0001 korak 4, ono sto je ostalo: polaznici grupnog termina u panelu i podsjetnici po polazniku.
 *
 * @phpstan-import-type Practice from PracticeSchedulingFixtures
 */
final class GroupSessionPanelAndRemindersTest extends TestCase
{
    use DatabaseTransactions;
    use PracticeSchedulingFixtures;

    /**
     * @return array{practice: Practice, session: Appointment, active: list<string>, cancelled: string}
     */
    private function groupSession(CarbonImmutable $start): array
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);
        $practice['service']->forceFill(['group_capacity' => 4])->save();
        $amina = $this->makePatient($practice['organization'], 'Amina Polaznica');
        $emir = $this->makePatient($practice['organization'], 'Emir Polaznik');
        $gone = $this->makePatient($practice['organization'], 'Odustao Polaznik');

        $session = Appointment::create([
            'organization_id' => $practice['organization']->id,
            'location_id' => $practice['location']->id,
            'provider_id' => $practice['provider']->id,
            'service_id' => $practice['service']->id,
            'slot' => new TimeRange($start, $start->addMinutes(60)),
            'status' => AppointmentStatus::Confirmed,
        ]);

        foreach ([[$amina, AppointmentAttendee::BOOKED], [$emir, AppointmentAttendee::BOOKED], [$gone, AppointmentAttendee::CANCELLED]] as [$patient, $status]) {
            AppointmentAttendee::create(['organization_id' => $practice['organization']->id, 'appointment_id' => $session->id, 'patient_identity_id' => $patient->id, 'status' => $status]);
        }

        return ['practice' => $practice, 'session' => $session, 'active' => [$amina->id, $emir->id], 'cancelled' => $gone->id];
    }

    public function test_panel_lists_active_attendees_and_fill_level(): void
    {
        ['practice' => $practice, 'session' => $session] = $this->groupSession($this->tomorrowAt('10:00'));

        $this->assertSame('2 / 4', AppointmentInfolist::attendeesSummary($session));
        $this->assertSame(['Amina Polaznica', 'Emir Polaznik'], AppointmentInfolist::attendeeLabels($session));

        $this->actAs($practice);
        Filament::setCurrentPanel(Filament::getPanel('practice'));
        /** @var Testable $page */
        $page = Livewire::test(ViewAppointment::class, ['record' => $session->getRouteKey()]);
        $page->assertSee('Amina Polaznica');
        $page->assertSee('Emir Polaznik');
        $page->assertDontSee('Odustao Polaznik');
    }

    public function test_reminders_go_to_each_active_attendee_of_a_group_session_once(): void
    {
        ['practice' => $practice, 'active' => $active, 'cancelled' => $cancelled] = $this->groupSession(CarbonImmutable::now()->addHours(3));
        $this->actAs($practice);
        $service = new AppointmentReminderService;

        $written = $service->sendDueReminders();

        $this->assertCount(4, $written, '2 aktivna polaznika x (sms + email)');
        $this->assertEqualsCanonicalizing($active, array_values(array_unique(array_map(static fn (NotificationLog $l): string => (string) $l->patient_identity_id, $written))));
        $this->assertSame(0, NotificationLog::query()->where('patient_identity_id', $cancelled)->count(), 'odjavljeni polaznik se ne podsjeca');

        $this->assertSame([], $service->sendDueReminders(), 'ponovni prolaz ne duplira (deduplikacija po polazniku)');
    }

    public function test_session_without_active_attendees_sends_no_reminders(): void
    {
        ['practice' => $practice, 'session' => $session] = $this->groupSession(CarbonImmutable::now()->addHours(3));
        $this->actAs($practice);
        AppointmentAttendee::query()->where('appointment_id', $session->id)->update(['status' => AppointmentAttendee::CANCELLED]);

        $this->assertSame([], (new AppointmentReminderService)->sendDueReminders());
    }
}
