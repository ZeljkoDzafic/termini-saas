<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Domain\Scheduling\IndirectBookingService;
use App\Enums\AppointmentStatus;
use App\Filament\Practice\Resources\Appointments\AppointmentResource;
use App\Filament\Practice\Resources\Appointments\Pages\CreateAppointment;
use App\Filament\Practice\Resources\Appointments\Pages\ListAppointments;
use App\Filament\Practice\Resources\Appointments\Pages\ViewAppointment;
use App\Filament\Practice\Resources\Appointments\Schemas\AppointmentBookingFields;
use App\Filament\Practice\Support\PracticeLang;
use App\Models\Appointment;
use App\Models\AppointmentResource as AppointmentResourceRow;
use App\Support\Authorization\Role;
use App\Support\Tenancy\TenantContext;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Feature\Filament\Support\PracticeSchedulingFixtures;
use Tests\TestCase;

/**
 * Spec 002 UX-02 / PX-02 — termini u Practice panelu, kroz stvaran Livewire put.
 *
 * Dokazuje:
 *   (a) tenant izolacija liste (Ustav §3);
 *   (b) "Novi termin" nudi samo slobodne slotove i bukira kroz BookingService (rezervisana stolica);
 *   (c) zauzet slot daje notifikaciju, ne 500 i ne dupli termin (Ustav §5);
 *   (d) potvrda i odbijanje zahtjeva, prijem, otkaz i no-show idu kroz domenske servise;
 *   (e) Edit stranica ne postoji;
 *   (f) uloga bez AppointmentManage ne vidi termine.
 */
final class PracticeAppointmentResourceTest extends TestCase
{
    use DatabaseTransactions;
    use PracticeSchedulingFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('practice'));

        // Isti strogi mod kao APP_ENV=local (AppServiceProvider): lijeno ucitavanje relacije u
        // UI-ju bi inace proslo testove, a srusilo panel svakom developeru lokalno.
        Model::shouldBeStrict();
    }

    protected function tearDown(): void
    {
        Model::shouldBeStrict(false);

        parent::tearDown();
    }

    public function test_list_shows_only_own_organizations_appointments(): void
    {
        $practiceA = $this->makeBookablePractice();
        $mine = $this->bookFor($practiceA, $this->makePatient($practiceA['organization'], 'Amina A'), $this->tomorrowAt());

        $practiceB = $this->makeBookablePractice();
        $theirs = $this->bookFor($practiceB, $this->makePatient($practiceB['organization'], 'Bojan B'), $this->tomorrowAt());

        $this->actAs($practiceA);

        Livewire::test(ListAppointments::class, ['activeTab' => 'all'])
            ->assertCanSeeTableRecords([$mine])
            ->assertCanNotSeeTableRecords([$theirs]);
    }

    public function test_slot_options_only_contain_free_slots(): void
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);
        $taken = $this->tomorrowAt('10:00');
        $this->bookFor($practice, $this->makePatient($practice['organization'], 'Amina'), $taken);

        $options = AppointmentBookingFields::slotOptions(
            $practice['location']->id,
            $practice['service']->id,
            $practice['provider']->id,
            $taken->toDateString(),
        );

        $this->assertNotEmpty($options);
        $this->assertArrayNotHasKey(AppointmentBookingFields::encodeSlot($practice['provider']->id, $taken), $options);
        $this->assertArrayHasKey(AppointmentBookingFields::encodeSlot($practice['provider']->id, $taken->addMinutes(30)), $options);
    }

    public function test_slot_options_without_chosen_dentist_list_every_dentist_under_strict_models(): void
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);

        $second = $this->makeProvider(['display_name' => 'Dr. Drugi Test']);
        $engagement = $this->makeEngagement($second, $practice['organization'], $practice['location']);
        for ($weekday = 0; $weekday <= 6; $weekday++) {
            $this->makeEngagementSchedule($engagement, $practice['location'], $weekday, '08:00:00', '16:00:00');
        }
        $this->makeChair($practice['organization'], $practice['location']);

        // Dva angazmana = kolekcija od dva modela, pa strogi mod (shouldBeStrict) prijavljuje
        // svako lijeno ucitavanje u availability engine-u — regresija koju je ovo otkrilo.
        $options = AppointmentBookingFields::slotOptions(
            $practice['location']->id,
            $practice['service']->id,
            null,
            $this->tomorrowAt()->toDateString(),
        );

        $start = $this->tomorrowAt('10:00');
        $this->assertArrayHasKey(AppointmentBookingFields::encodeSlot($practice['provider']->id, $start), $options);
        $this->assertArrayHasKey(AppointmentBookingFields::encodeSlot($second->id, $start), $options);
        $this->assertStringContainsString('Dr. Drugi Test', $options[AppointmentBookingFields::encodeSlot($second->id, $start)]);
    }

    public function test_calendar_click_prefills_and_picks_clicked_time_once_service_is_chosen(): void
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);
        $start = $this->tomorrowAt('11:00');

        /** @var Testable $form */
        $form = Livewire::withQueryParams([
            'date' => $start->toDateString(),
            'time' => '11:00',
            'location' => $practice['location']->id,
            'provider' => $practice['provider']->id,
        ])->test(CreateAppointment::class);

        $form->assertSchemaStateSet([
            'location_id' => $practice['location']->id,
            'provider_id' => $practice['provider']->id,
            'date' => $start->toDateString(),
            'slot' => null,
        ]);

        $form->fillForm(['service_id' => $practice['service']->id]);

        $form->assertSchemaStateSet([
            'slot' => AppointmentBookingFields::encodeSlot($practice['provider']->id, $start),
        ]);
    }

    public function test_staff_books_appointment_through_booking_service_and_chair_is_reserved(): void
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);
        $patient = $this->makePatient($practice['organization'], 'Amina Hodžić');
        $start = $this->tomorrowAt('11:00');

        Livewire::test(CreateAppointment::class)
            ->fillForm([
                'patient_identity_id' => $patient->id,
                'location_id' => $practice['location']->id,
                'service_id' => $practice['service']->id,
                'provider_id' => $practice['provider']->id,
                'date' => $start->toDateString(),
                'slot' => AppointmentBookingFields::encodeSlot($practice['provider']->id, $start),
            ])
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertNotified(PracticeLang::t('practice.appointment.notifications.booked'));

        $appointment = Appointment::query()->where('patient_identity_id', $patient->id)->sole();
        $this->assertSame(AppointmentStatus::Confirmed, $appointment->status);
        $this->assertSame('staff', $appointment->source);
        $this->assertTrue($appointment->slot->start?->equalTo($start));
        $this->assertSame(1, AppointmentResourceRow::query()->where('appointment_id', $appointment->id)->where('active', true)->count());
    }

    public function test_slot_taken_while_form_is_open_is_rejected_without_second_appointment(): void
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);
        $start = $this->tomorrowAt('12:00');
        $second = $this->makePatient($practice['organization'], 'Drugi');

        $form = Livewire::test(CreateAppointment::class)
            ->fillForm([
                'patient_identity_id' => $second->id,
                'location_id' => $practice['location']->id,
                'service_id' => $practice['service']->id,
                'provider_id' => $practice['provider']->id,
                'date' => $start->toDateString(),
                'slot' => AppointmentBookingFields::encodeSlot($practice['provider']->id, $start),
            ]);

        // Neko drugi (npr. javni booking) zauzme isti slot dok je forma otvorena.
        $first = $this->bookFor($practice, $this->makePatient($practice['organization'], 'Prvi'), $start);

        // Slot vise nije medju slobodnima, pa ga forma odbija prije transakcije. Ako bi trka
        // prosla i tu provjeru, BookingService baca SlotNoLongerAvailableException
        // (BookingConcurrencyTest), sto CreateAppointment pretvara u notifikaciju.
        $form->call('create')
            ->assertHasFormErrors(['slot']);

        $this->assertSame(0, Appointment::query()->where('patient_identity_id', $second->id)->count());
        $this->assertSame(AppointmentStatus::Confirmed, $first->fresh()?->status);
    }

    public function test_reception_flow_check_in_start_complete(): void
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);
        $appointment = $this->bookFor($practice, $this->makePatient($practice['organization'], 'Amina'), $this->tomorrowAt());

        Livewire::test(ListAppointments::class, ['activeTab' => 'all'])
            ->assertTableActionVisible('checkIn', $appointment)
            ->assertTableActionHidden('complete', $appointment)
            ->callTableAction('checkIn', $appointment)
            ->callTableAction('start', $appointment)
            ->callTableAction('complete', $appointment);

        $this->assertSame(AppointmentStatus::Completed, $appointment->refresh()->status);
    }

    public function test_cancel_action_releases_chair(): void
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);
        $appointment = $this->bookFor($practice, $this->makePatient($practice['organization'], 'Amina'), $this->tomorrowAt());

        Livewire::test(ViewAppointment::class, ['record' => $appointment->getRouteKey()])
            ->callAction('cancel', ['reason' => 'patient_request', 'offer_to_waitlist' => false])
            ->assertNotified(PracticeLang::t('practice.appointment.notifications.cancelled'));

        $this->assertSame(AppointmentStatus::Cancelled, $appointment->refresh()->status);
        $this->assertSame(0, AppointmentResourceRow::query()->where('appointment_id', $appointment->id)->where('active', true)->count());
    }

    public function test_no_show_action_marks_and_releases(): void
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);
        $appointment = $this->bookFor($practice, $this->makePatient($practice['organization'], 'Amina'), $this->tomorrowAt());

        Livewire::test(ListAppointments::class, ['activeTab' => 'all'])
            ->callTableAction('noShow', $appointment);

        $this->assertSame(AppointmentStatus::NoShow, $appointment->refresh()->status);
        $this->assertSame(0, AppointmentResourceRow::query()->where('appointment_id', $appointment->id)->where('active', true)->count());
    }

    public function test_requested_appointment_is_confirmed_with_chosen_slot(): void
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);
        $patient = $this->makePatient($practice['organization'], 'Amina');
        $start = $this->tomorrowAt('13:00');

        $request = app(IndirectBookingService::class)->request(
            $practice['service'],
            $practice['location'],
            $start,
            $start->addMinutes(30),
            $patient->id,
        );

        Livewire::test(ListAppointments::class, ['activeTab' => 'requests'])
            ->assertCanSeeTableRecords([$request])
            ->assertTableActionHidden('checkIn', $request)
            ->callTableAction('confirmRequest', $request, [
                'location_id' => $practice['location']->id,
                'service_id' => $practice['service']->id,
                'provider_id' => $practice['provider']->id,
                'date' => $start->toDateString(),
                'slot' => AppointmentBookingFields::encodeSlot($practice['provider']->id, $start),
            ])
            ->assertHasNoTableActionErrors()
            ->assertNotified(PracticeLang::t('practice.appointment.notifications.confirmed'));

        $request->refresh();
        $this->assertSame(AppointmentStatus::Confirmed, $request->status);
        $this->assertSame($practice['provider']->id, $request->provider_id);
        $this->assertSame(1, AppointmentResourceRow::query()->where('appointment_id', $request->id)->where('active', true)->count());
    }

    public function test_confirming_request_keeps_its_location_even_if_form_sends_another(): void
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);
        $other = $this->makeLocation($practice['organization'], ['name' => 'Druga lokacija']);
        $start = $this->tomorrowAt('13:00');
        $request = app(IndirectBookingService::class)->request($practice['service'], $practice['location'], $start, $start->addMinutes(30), $this->makePatient($practice['organization'], 'Lok')->id);

        Livewire::test(ListAppointments::class, ['activeTab' => 'requests'])
            ->callTableAction('confirmRequest', $request, [
                'location_id' => $other->id,
                'service_id' => $practice['service']->id,
                'provider_id' => $practice['provider']->id,
                'date' => $start->toDateString(),
                'slot' => AppointmentBookingFields::encodeSlot($practice['provider']->id, $start),
            ]);

        // Polje je u UI zakljucano; podmetnuta lokacija ne smije dovesti do stolice na jednoj, a
        // termina na drugoj lokaciji. Zahtjev ostaje na svojoj lokaciji, a svaka rezervisana
        // stolica je na istoj lokaciji.
        $request->refresh();
        $this->assertSame($practice['location']->id, $request->location_id);

        foreach (AppointmentResourceRow::query()->where('appointment_id', $request->id)->where('active', true)->with('resource')->get() as $chair) {
            $this->assertSame($request->location_id, $chair->resource?->location_id);
        }

        // Normalna potvrda (lokacija zahtjeva) i dalje radi.
        Livewire::test(ListAppointments::class, ['activeTab' => 'requests'])
            ->callTableAction('confirmRequest', $request, [
                'service_id' => $practice['service']->id,
                'provider_id' => $practice['provider']->id,
                'date' => $start->toDateString(),
                'slot' => AppointmentBookingFields::encodeSlot($practice['provider']->id, $start),
            ])
            ->assertHasNoTableActionErrors();

        $this->assertSame(AppointmentStatus::Confirmed, $request->refresh()->status);
        $chair = AppointmentResourceRow::query()->where('appointment_id', $request->id)->where('active', true)->with('resource')->sole();
        $this->assertSame($practice['location']->id, $chair->resource?->location_id);
    }

    public function test_requested_appointment_can_be_rejected(): void
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);
        $start = $this->tomorrowAt('14:00');
        $request = app(IndirectBookingService::class)->request($practice['service'], $practice['location'], $start, $start->addMinutes(30), null);

        Livewire::test(ListAppointments::class, ['activeTab' => 'requests'])
            ->callTableAction('reject', $request);

        $this->assertSame(AppointmentStatus::Cancelled, $request->refresh()->status);
    }

    public function test_appointment_has_no_edit_page(): void
    {
        $this->assertArrayNotHasKey('edit', AppointmentResource::getPages());
    }

    public function test_role_without_appointment_permission_cannot_list_appointments(): void
    {
        $practice = $this->makeBookablePractice(Role::AuditorDpo);
        $this->actAs($practice);

        $this->assertFalse(AppointmentResource::canViewAny());
    }

    public function test_requests_tab_badge_counts_only_own_requests(): void
    {
        $practiceA = $this->makeBookablePractice();
        $practiceB = $this->makeBookablePractice();
        $start = $this->tomorrowAt('15:00');

        app(TenantContext::class)->runFor($practiceB['organization']->id, fn () => app(IndirectBookingService::class)
            ->request($practiceB['service'], $practiceB['location'], $start, $start->addMinutes(30), null));

        $this->actAs($practiceA);

        $this->assertNull(AppointmentResource::getNavigationBadge());

        app(IndirectBookingService::class)->request($practiceA['service'], $practiceA['location'], $start, $start->addMinutes(30), null);

        $this->assertSame('1', AppointmentResource::getNavigationBadge());
    }
}
