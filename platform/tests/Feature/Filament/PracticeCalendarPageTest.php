<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Domain\Scheduling\BookingService;
use App\Domain\Scheduling\CancellationService;
use App\Domain\Scheduling\IndirectBookingService;
use App\Filament\Practice\Pages\Calendar;
use App\Filament\Practice\Pages\PrintSchedule;
use App\Filament\Practice\Resources\Appointments\AppointmentResource;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\ProviderColor;
use App\Models\ServicePhase;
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
 * Spec 002 UX-01 / PX-01 — kalendar ordinacije.
 */
final class PracticeCalendarPageTest extends TestCase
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

    public function test_day_view_shows_own_appointments_in_provider_column_and_not_other_tenants(): void
    {
        $practiceA = $this->makeBookablePractice();
        $start = $this->tomorrowAt('10:00');
        $this->bookFor($practiceA, $this->makePatient($practiceA['organization'], 'Amina Ordinacija A'), $start);

        $practiceB = $this->makeBookablePractice();
        $this->bookFor($practiceB, $this->makePatient($practiceB['organization'], 'Bojan Ordinacija B'), $start);

        $this->actAs($practiceA);

        Livewire::test(Calendar::class, ['date' => $start->toDateString()])
            ->assertOk()
            ->assertSee('Amina Ordinacija A')
            ->assertSee('Dr. Lejla Test')
            ->assertSee('10:00 – 10:30')
            ->assertDontSee('Bojan Ordinacija B')
            ->assertSee('--dh-provider: '.ProviderColor::for((string) $practiceA['provider']->id), false);
    }

    public function test_passive_phases_of_a_service_are_shaded_inside_the_event_and_plain_events_have_none(): void
    {
        $practice = $this->makeBookablePractice();
        $start = $this->tomorrowAt('10:00');
        $plain = $this->makePatient($practice['organization'], 'Bez Faza Klijent');
        $this->bookFor($practice, $plain, $start->addHours(3));

        $phased = $this->makeService($practice['organization'], ['name' => 'Farbanje', 'duration_min' => 40]);
        app(TenantContext::class)->set($practice['organization']->id);
        foreach ([['active', 10], ['passive', 20], ['active', 10]] as $i => [$kind, $minutes]) {
            ServicePhase::create(['organization_id' => $practice['organization']->id, 'service_id' => $phased->id, 'position' => $i + 1, 'kind' => $kind, 'duration_min' => $minutes]);
        }
        app(BookingService::class)->confirm($phased, $practice['location'], $practice['engagement'], $start, $start->addMinutes(40), $this->makePatient($practice['organization'], 'Faze Klijent')->id);

        $this->actAs($practice);

        /** @var Testable $page */
        $page = Livewire::test(Calendar::class, ['date' => $start->toDateString()]);
        $page->assertOk()
            ->assertSee('Faze Klijent')
            ->assertSee('top: 25%; height: 50%', false)
            ->assertSee(PracticeLang::t('practice.calendar.passive_phase'));

        $this->assertSame(1, substr_count($page->html(), 'class="dh-cal-phase"'), 'samo termin sa pasivnom fazom ima sjenceni segment');
    }

    public function test_service_color_marks_the_event_and_events_without_color_stay_unchanged(): void
    {
        $practice = $this->makeBookablePractice();
        $start = $this->tomorrowAt('10:00');
        $this->bookFor($practice, $this->makePatient($practice['organization'], 'Boja Klijent'), $start);
        $this->bookFor($practice, $this->makePatient($practice['organization'], 'Bez Boje'), $this->tomorrowAt('12:00'));
        $this->actAs($practice);

        $component = Livewire::test(Calendar::class, ['date' => $start->toDateString()]);
        $this->assertStringNotContainsString('--dh-service:', $component->html());

        $practice['service']->forceFill(['color' => '#ff5a36'])->save();
        $html = Livewire::test(Calendar::class, ['date' => $start->toDateString()])->html();

        $this->assertStringContainsString('--dh-service: #ff5a36', $html);
        $this->assertStringContainsString('dh-cal-event-dot', $html);
    }

    public function test_print_schedule_lists_day_with_contact_and_without_other_tenants(): void
    {
        $practiceA = $this->makeBookablePractice();
        $start = $this->tomorrowAt('09:00');
        $this->bookFor($practiceA, $this->makePatient($practiceA['organization'], 'Stampa Pacijent'), $start);
        $practiceB = $this->makeBookablePractice();
        $this->bookFor($practiceB, $this->makePatient($practiceB['organization'], 'Tudji Pacijent'), $start);

        $this->actAs($practiceA);

        Livewire::test(PrintSchedule::class, ['date' => $start->toDateString(), 'location' => (string) $practiceA['location']->id])
            ->assertOk()
            ->assertSee('Stampa Pacijent')
            ->assertSee('09:00 – 09:30')
            ->assertSee(PracticeLang::t('practice.print_schedule.footer'))
            ->assertDontSee('Tudji Pacijent');

        Livewire::test(Calendar::class, ['date' => $start->toDateString()])->assertActionVisible('print');
    }

    public function test_provider_color_is_stable_and_absent_for_unassigned(): void
    {
        $this->assertSame(ProviderColor::for('a1b2'), ProviderColor::for('a1b2'));
        $this->assertMatchesRegularExpression('/^#[0-9A-F]{6}$/', (string) ProviderColor::for('a1b2'));
        $this->assertNull(ProviderColor::for(null));
    }

    public function test_dentist_with_ended_engagement_keeps_a_column_for_existing_appointments(): void
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);
        $start = $this->tomorrowAt('10:00');
        $this->bookFor($practice, $this->makePatient($practice['organization'], 'Bivsi Stomatolog Pacijent'), $start);

        // Zakazivanje iskljuceno nakon sto je termin vec potvrdjen.
        $practice['engagement']->forceFill(['booking_enabled' => false])->save();

        $calendar = Livewire::test(Calendar::class, ['date' => $start->toDateString()]);
        $calendar->assertSee('Bivsi Stomatolog Pacijent');
        $calendar->assertSee($practice['provider']->display_name);
    }

    public function test_month_view_shows_day_counts_and_opens_day(): void
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);
        $start = $this->tomorrowAt('10:00');
        $this->bookFor($practice, $this->makePatient($practice['organization'], 'Mjesec Pacijent'), $start);

        $calendar = Livewire::test(Calendar::class, ['date' => $start->toDateString(), 'mode' => 'month']);
        $calendar->assertSee('Mjesec Pacijent');
        $calendar->call('openDay', $start->toDateString());
        $calendar->assertSet('mode', 'day');
        $calendar->call('setMode', 'month');
        $calendar->call('next');
        $calendar->assertSet('date', $start->addMonth()->toDateString());
    }

    public function test_cancelled_appointment_is_not_drawn(): void
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);
        $start = $this->tomorrowAt('11:00');
        $appointment = $this->bookFor($practice, $this->makePatient($practice['organization'], 'Otkazani Pacijent'), $start);
        app(CancellationService::class)->cancel($appointment, offerToWaitlist: false);

        Livewire::test(Calendar::class, ['date' => $start->toDateString()])
            ->assertDontSee('Otkazani Pacijent');
    }

    public function test_request_without_provider_is_in_unassigned_column(): void
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);
        $start = $this->tomorrowAt('09:00');
        app(IndirectBookingService::class)->request($practice['service'], $practice['location'], $start, $start->addMinutes(30), $this->makePatient($practice['organization'], 'Zahtjev Pacijent')->id);

        $calendar = Livewire::test(Calendar::class, ['date' => $start->toDateString()]);
        $calendar->assertSee(PracticeLang::t('practice.calendar.unassigned'));
        $calendar->assertSee('Zahtjev Pacijent');
    }

    public function test_week_view_and_navigation(): void
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);
        $start = $this->tomorrowAt('10:00');
        $this->bookFor($practice, $this->makePatient($practice['organization'], 'Sedmicni Pacijent'), $start);

        $calendar = Livewire::test(Calendar::class, ['date' => $start->toDateString()]);

        $calendar->call('setMode', 'week');
        $calendar->assertSet('mode', 'week');
        $calendar->assertSee('Sedmicni Pacijent');

        $calendar->call('next');
        $calendar->assertSet('date', $start->addWeek()->toDateString());
        $calendar->assertDontSee('Sedmicni Pacijent');

        $calendar->call('openDay', $start->toDateString());
        $calendar->assertSet('mode', 'day');
        $calendar->assertSee('Sedmicni Pacijent');
    }

    public function test_appointment_outside_opening_hours_extends_the_visible_window(): void
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);
        $late = $this->tomorrowAt('19:00');

        // Termin van radnog vremena (npr. uneseno ranije ili hitno) se nikad ne smije izgubiti.
        app(TenantContext::class)->runFor($practice['organization']->id, fn () => app(IndirectBookingService::class)
            ->request($practice['service'], $practice['location'], $late, $late->addMinutes(30), $this->makePatient($practice['organization'], 'Kasni Pacijent')->id));

        $calendar = Livewire::test(Calendar::class, ['date' => $late->toDateString()]);
        $calendar->assertSee('Kasni Pacijent');
        $calendar->assertSee('19:00');
    }

    public function test_invalid_url_state_falls_back_to_today_and_day_mode(): void
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);

        $calendar = Livewire::test(Calendar::class, ['date' => 'nije-datum', 'mode' => 'godina', 'location' => 'tudja-lokacija']);
        $calendar->assertSet('mode', 'day');
        $calendar->assertSet('location', $practice['location']->id);
        $calendar->assertSet('date', now('Europe/Sarajevo')->toDateString());
    }

    public function test_role_without_appointment_permission_cannot_open_calendar(): void
    {
        $practice = $this->makeBookablePractice(Role::AuditorDpo);
        $this->actAs($practice);

        $this->assertFalse(Calendar::canAccess());
    }

    public function test_new_pages_render_through_full_panel_layout_in_every_locale(): void
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);
        $appointment = $this->bookFor($practice, $this->makePatient($practice['organization'], 'Render Pacijent'), $this->tomorrowAt());

        $urls = [
            Calendar::getUrl(['date' => $this->tomorrowAt()->toDateString()]),
            Calendar::getUrl(['mode' => 'week']),
            AppointmentResource::getUrl('index'),
            AppointmentResource::getUrl('create', ['date' => $this->tomorrowAt()->toDateString(), 'time' => '10:30']),
            AppointmentResource::getUrl('view', ['record' => $appointment]),
        ];

        foreach (['sr', 'sr-Cyrl', 'hr', 'sl', 'mk', 'en'] as $locale) {
            $practice['user']->forceFill(['locale' => $locale])->save();

            foreach ($urls as $url) {
                $html = (string) $this->withSession(['active_organization_id' => $practice['organization']->id])
                    ->get($url)
                    ->assertOk()
                    ->assertSee(__('practice.nav.schedule', [], $locale))
                    ->getContent();

                // Neprevedeni kljuc bi se pojavio kao "practice.appointment.fields.x".
                $this->assertDoesNotMatchRegularExpression('/practice\.(nav|common|status|source|appointment|calendar|dashboard)\.[a-z_]+/', $html, "{$locale} {$url}");
            }
        }
    }

    public function test_overlapping_events_share_column_width(): void
    {
        /** @var array{id: string, column: string, top: float, height: float, time: string, patient: string, service: string, serviceColor: ?string, provider: ?string, status: string, class: string, tone: string, url: string, compact: bool, movable: bool, lane: int, lanes: int, passive: list<array{top: float, height: float}>} $base */
        $base = ['id' => 'x', 'column' => 'c', 'top' => 0.0, 'height' => 10.0, 'time' => '', 'patient' => '', 'service' => '', 'serviceColor' => null, 'provider' => null, 'status' => '', 'class' => '', 'tone' => 'blue', 'url' => '', 'compact' => false, 'movable' => false, 'lane' => 0, 'lanes' => 1, 'passive' => []];

        $events = Calendar::assignLanes([
            ['startMin' => 600, 'endMin' => 630] + $base,
            ['startMin' => 600, 'endMin' => 660] + $base,
            ['startMin' => 630, 'endMin' => 660] + $base,
            ['startMin' => 700, 'endMin' => 730] + $base,
        ]);

        $this->assertSame([0, 1, 0, 0], array_column($events, 'lane'));
        $this->assertSame([2, 2, 2, 1], array_column($events, 'lanes'));
    }
}
