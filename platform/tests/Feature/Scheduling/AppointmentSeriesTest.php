<?php

declare(strict_types=1);

namespace Tests\Feature\Scheduling;

use App\Domain\Scheduling\AppointmentSeriesService;
use App\Enums\AppointmentStatus;
use App\Domain\Scheduling\SlotNoLongerAvailableException;
use App\Events\AppointmentConfirmed;
use App\Events\AppointmentRescheduled;
use App\Filament\Practice\Resources\Appointments\Pages\CreateAppointment;
use App\Filament\Practice\Resources\Appointments\Pages\ViewAppointment;
use App\Filament\Practice\Resources\Appointments\Schemas\AppointmentBookingFields;
use App\Models\Appointment;
use App\Models\AppointmentSeries;
use App\Models\Location;
use App\Models\Organization;
use App\Models\PatientIdentity;
use App\Models\Provider;
use App\Models\ProviderBusyInterval;
use App\Models\ProviderEngagement;
use App\Models\Service;
use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Tests\Feature\Filament\Support\PracticeSchedulingFixtures;
use Tests\TestCase;

/**
 * Ponavljajuci termini: serija je recept, svaki termin je obican termin kroz BookingService; izuzeci, konflikti, jedna poruka klijentu, otkazivanje serije.
 */
final class AppointmentSeriesTest extends TestCase
{
    use DatabaseTransactions;
    use PracticeSchedulingFixtures;

    /** @var array{organization: Organization, user: User, location: Location, provider: Provider, engagement: ProviderEngagement, service: Service} */
    private array $practice;

    private PatientIdentity $patient;

    protected function setUp(): void
    {
        parent::setUp();
        $this->practice = $this->makeBookablePractice();
        $this->actAs($this->practice);
        $this->patient = $this->makePatient($this->practice['organization'], 'Amina Hodžić');
    }

    private function start(): CarbonImmutable
    {
        return CarbonImmutable::parse('tomorrow 10:00', 'Europe/Sarajevo')->addDays(2);
    }

    /**
     * @param  list<string>  $excluded
     * @param  'skip'|'abort'  $onConflict
     * @return array{series: AppointmentSeries|null, created: list<Appointment>, skipped: list<array{at: CarbonImmutable, reason: string}>}
     */
    private function make(string $frequency = 'weekly', ?int $count = 4, array $excluded = [], string $onConflict = 'skip'): array
    {
        return app(AppointmentSeriesService::class)->create(
            $this->practice['service'],
            $this->practice['location'],
            $this->practice['engagement'],
            $this->patient->id,
            $this->start(),
            $frequency,
            $count,
            null,
            $excluded,
            $onConflict,
        );
    }

    public function test_weekly_series_creates_ordinary_appointments_with_the_same_wall_clock_time(): void
    {
        $result = $this->make();

        $this->assertCount(4, $result['created']);
        $this->assertInstanceOf(AppointmentSeries::class, $result['series']);
        $this->assertSame([], $result['skipped']);

        $starts = array_map(fn (Appointment $a): string => $a->slot->start?->setTimezone('Europe/Sarajevo')->format('D H:i') ?? '', $result['created']);
        $this->assertSame(1, count(array_unique($starts)), 'isti dan u sedmici i sat');

        foreach ($result['created'] as $a) {
            $this->assertSame(AppointmentStatus::Confirmed, $a->status);
            $this->assertSame($result['series']->id, $a->series_id);
            $this->assertSame(1, ProviderBusyInterval::query()->where('appointment_id', $a->id)->where('active', true)->count());
        }
    }

    public function test_biweekly_excluded_dates_are_skipped_and_do_not_count(): void
    {
        $second = $this->start()->addWeeks(2)->setTimezone('Europe/Sarajevo')->toDateString();
        $result = $this->make('biweekly', 3, [$second, 'nije-datum']);

        $this->assertCount(3, $result['created']);
        $dates = array_map(fn (Appointment $a): string => $a->slot->start?->setTimezone('Europe/Sarajevo')->toDateString() ?? '', $result['created']);
        $this->assertNotContains($second, $dates);
        $this->assertSame($this->start()->addWeeks(6)->setTimezone('Europe/Sarajevo')->toDateString(), $dates[2]);
    }

    public function test_dst_change_keeps_local_time(): void
    {
        $service = app(AppointmentSeriesService::class);
        $first = CarbonImmutable::parse('2027-03-20 10:00', 'Europe/Sarajevo')->utc();
        $dates = $service->dates($first, 'Europe/Sarajevo', 'weekly', 3, null);

        $this->assertSame('09:00', $dates[0]->format('H:i'));
        $this->assertSame('08:00', $dates[2]->format('H:i'), 'poslije prelaska na ljetno vrijeme (28.3.) isti lokalni sat');
        $this->assertSame('10:00', $dates[2]->setTimezone('Europe/Sarajevo')->format('H:i'));
    }

    public function test_series_requires_count_or_end_date_and_is_capped(): void
    {
        $service = app(AppointmentSeriesService::class);
        $first = $this->start();

        $this->assertCount(52, $service->dates($first, 'Europe/Sarajevo', 'weekly', 500, null));
        $until = $first->addWeeks(3)->setTimezone('Europe/Sarajevo');
        $this->assertCount(4, $service->dates($first, 'Europe/Sarajevo', 'weekly', null, $until));

        $this->expectException(\InvalidArgumentException::class);
        $service->dates($first, 'Europe/Sarajevo', 'weekly', null, null);
    }

    public function test_conflicting_date_is_skipped_or_aborts_the_whole_series(): void
    {
        $other = $this->makePatient($this->practice['organization'], 'Drugi Klijent');
        $this->bookFor($this->practice, $other, $this->start()->addWeek());

        $result = $this->make();
        $this->assertCount(3, $result['created']);
        $this->assertCount(1, $result['skipped']);
        $this->assertSame(AppointmentSeriesService::CONFLICT_TAKEN, $result['skipped'][0]['reason']);

        $before = [AppointmentSeries::query()->count(), Appointment::query()->count()];
        $aborted = $this->make(onConflict: 'abort');
        $this->assertNull($aborted['series']);
        $this->assertSame([], $aborted['created']);
        $this->assertSame($before, [AppointmentSeries::query()->count(), Appointment::query()->count()], 'abort ne ostavlja nista');
    }

    public function test_only_the_first_appointment_notifies_the_client(): void
    {
        Event::fake([AppointmentConfirmed::class]);
        $this->make();

        Event::assertDispatchedTimes(AppointmentConfirmed::class, 4);
        Event::assertDispatched(AppointmentConfirmed::class, fn (AppointmentConfirmed $e): bool => $e->quiet === false);
        $quiet = 0;
        Event::assertDispatched(AppointmentConfirmed::class, function (AppointmentConfirmed $e) use (&$quiet): bool {
            $quiet += $e->quiet ? 1 : 0;

            return true;
        });
        $this->assertSame(3, $quiet);
    }

    public function test_cancel_from_cancels_future_occurrences_and_cancel_occurrence_marks_an_exception(): void
    {
        $result = $this->make();
        $service = app(AppointmentSeriesService::class);
        $series = $result['series'];
        $this->assertInstanceOf(AppointmentSeries::class, $series);

        $service->cancelOccurrence($result['created'][1]);
        $this->assertSame(AppointmentStatus::Cancelled, $result['created'][1]->refresh()->status);
        $this->assertTrue($result['created'][1]->refresh()->series_exception);
        $this->assertSame(AppointmentStatus::Confirmed, $result['created'][0]->refresh()->status);

        $n = $service->cancelFrom($series, $result['created'][2]->slot->start);
        $this->assertSame(2, $n, 'treci i cetvrti; drugi je vec otkazan');
        $this->assertSame(AppointmentStatus::Confirmed, $result['created'][0]->refresh()->status);
        $this->assertSame('active', $series->refresh()->status);

        $service->cancelFrom($series, $this->start());
        $this->assertSame('cancelled', $series->refresh()->status);
    }

    public function test_move_from_shifts_this_and_all_following_confirmed_occurrences_by_the_same_days_and_time(): void
    {
        Event::fake([AppointmentRescheduled::class]);
        $result = $this->make('weekly', 4);
        $service = app(AppointmentSeriesService::class);
        $series = $result['series'];
        $this->assertInstanceOf(AppointmentSeries::class, $series);
        $second = $result['created'][1];
        $secondStart = $second->slot->start;
        $this->assertInstanceOf(CarbonImmutable::class, $secondStart);
        $service->cancelOccurrence($result['created'][2]);

        $target = $secondStart->setTimezone('Europe/Sarajevo')->addDay()->setTime(11, 30)->utc();
        $moved = $service->moveFrom($series, $second, $target);

        $this->assertCount(2, $moved, 'drugi i cetvrti; treci je otkazan, prvi je raniji');
        $this->assertSame($target->toIso8601String(), $moved[0]->slot->start?->utc()->toIso8601String());
        $fourth = $result['created'][3]->refresh();
        $this->assertSame($secondStart->setTimezone('Europe/Sarajevo')->addWeeks(2)->addDay()->format('Y-m-d').' 11:30', $fourth->slot->start?->setTimezone('Europe/Sarajevo')->format('Y-m-d H:i'));
        $this->assertSame($this->start()->setTimezone('Europe/Sarajevo')->format('Y-m-d H:i'), $result['created'][0]->refresh()->slot->start?->setTimezone('Europe/Sarajevo')->format('Y-m-d H:i'), 'raniji termin se ne dira');
        Event::assertDispatchedTimes(AppointmentRescheduled::class, 2);
    }

    public function test_move_from_is_all_or_nothing_when_one_occurrence_cannot_move(): void
    {
        Event::fake([AppointmentRescheduled::class]);
        $result = $this->make('weekly', 3);
        $service = app(AppointmentSeriesService::class);
        $series = $result['series'];
        $this->assertInstanceOf(AppointmentSeries::class, $series);
        $first = $result['created'][0];
        $before = array_map(fn (Appointment $a): string => $a->refresh()->slot->start?->utc()->toIso8601String() ?? '', $result['created']);

        // Treci termin bi sletio van radnog vremena (16:00-16:30 nije u 08-16): cijela serija mora ostati kako je bila.
        $firstStart = $first->slot->start;
        $this->assertInstanceOf(CarbonImmutable::class, $firstStart);
        $this->expectException(SlotNoLongerAvailableException::class);

        try {
            $service->moveFrom($series, $first, $firstStart->setTimezone('Europe/Sarajevo')->setTime(16, 0)->utc());
        } finally {
            $after = array_map(fn (Appointment $a): string => $a->refresh()->slot->start?->utc()->toIso8601String() ?? '', $result['created']);
            $this->assertSame($before, $after, 'nista nije premjesteno');
            Event::assertNotDispatched(AppointmentRescheduled::class);
        }
    }

    public function test_panel_creates_a_series_and_cancels_it_from_the_view_page(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('practice'));
        $start = $this->start();

        Livewire::test(CreateAppointment::class)
            ->fillForm([
                'patient_identity_id' => $this->patient->id,
                'location_id' => $this->practice['location']->id,
                'service_id' => $this->practice['service']->id,
                'provider_id' => $this->practice['provider']->id,
                'date' => $start->toDateString(),
                'slot' => AppointmentBookingFields::encodeSlot($this->practice['provider']->id, $start),
                'repeat' => true,
                'repeat_frequency' => 'weekly',
                'repeat_count' => 3,
                'repeat_on_conflict' => 'skip',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $series = AppointmentSeries::query()->sole();
        $first = Appointment::query()->where('series_id', $series->id)->orderByRaw('lower(slot)')->get();
        $this->assertCount(3, $first);

        Livewire::test(ViewAppointment::class, ['record' => $first->first()?->getKey()])
            ->callAction('cancelSeries');

        $this->assertSame(0, Appointment::query()->where('series_id', $series->id)->where('status', '!=', AppointmentStatus::Cancelled->value)->count());
        $this->assertSame('cancelled', $series->refresh()->status);
    }
}
