<?php

declare(strict_types=1);

namespace Tests\Feature\Public;

use App\Domain\Marketplace\SlotDiscoveryService;
use App\Domain\Scheduling\CancellationService;
use App\Domain\Scheduling\PublicBookingService;
use App\Domain\Scheduling\SlotNoLongerAvailableException;
use App\Enums\BookingMode;
use App\Models\Appointment;
use App\Models\Service;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Tests\Feature\Filament\Support\PracticeSchedulingFixtures;
use Tests\TestCase;

/**
 * Limit rezervacija po danu (lokacija, usluga, pruzalac), minimalna najava i horizont po usluzi
 * te buffer prije/poslije termina. Limit vazi za javne kanale; osoblje u panelu ga zaobilazi.
 *
 * @phpstan-import-type Practice from PracticeSchedulingFixtures
 */
final class BookingLimitsTest extends TestCase
{
    use DatabaseTransactions;
    use PracticeSchedulingFixtures;

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_location_daily_limit_hides_the_rest_of_the_day_and_blocks_booking(): void
    {
        $practice = $this->publicPractice();
        $practice['location']->forceFill(['max_bookings_per_day' => 2])->save();
        $day = $this->tomorrowAt('10:00');

        $this->guest($practice, $day);
        $this->assertNotSame([], $this->freeSlots($practice, $day), 'jedan termin od dva: dan je jos otvoren');

        $this->guest($practice, $day->addHour());
        $this->assertSame([], $this->freeSlots($practice, $day), 'dva od dva: dan je pun');

        $this->expectException(SlotNoLongerAvailableException::class);
        $this->guest($practice, $day->addHours(2));
    }

    public function test_service_limit_applies_only_to_that_service(): void
    {
        $practice = $this->publicPractice();
        $other = $this->makeOtherService($practice);
        $practice['service']->forceFill(['max_bookings_per_day' => 1])->save();
        $day = $this->tomorrowAt('10:00');

        $this->guest($practice, $day);

        $this->assertSame([], $this->freeSlots($practice, $day));
        $this->assertNotSame([], $this->freeSlots($practice, $day, $other));
    }

    public function test_provider_limit_uses_the_engagement_on_this_location(): void
    {
        $practice = $this->publicPractice();
        $day = $this->tomorrowAt('10:00');
        $practice['engagement']->forceFill(['max_bookings_per_day' => 1])->save();

        $this->guest($practice, $day);

        $this->assertSame([], $this->freeSlots($practice, $day));
        // Sljedeci dan je nezavisan.
        $this->assertNotSame([], $this->freeSlots($practice, $day->addDay()));
    }

    public function test_cancelled_appointments_free_the_quota(): void
    {
        $practice = $this->publicPractice();
        $practice['location']->forceFill(['max_bookings_per_day' => 1])->save();
        $day = $this->tomorrowAt('10:00');

        $appointment = $this->guest($practice, $day);
        $this->assertSame([], $this->freeSlots($practice, $day));

        app(TenantContext::class)->set($practice['organization']->id);
        app(CancellationService::class)->cancel(Appointment::query()->findOrFail($appointment->id), offerToWaitlist: false);
        app(TenantContext::class)->forget();

        $this->assertNotSame([], $this->freeSlots($practice, $day));
    }

    public function test_staff_can_still_book_above_the_limit(): void
    {
        $practice = $this->publicPractice();
        $practice['location']->forceFill(['max_bookings_per_day' => 1])->save();
        $day = $this->tomorrowAt('10:00');
        $this->guest($practice, $day);

        $this->actAs($practice);
        $second = $this->bookFor($practice, $this->makePatient($practice['organization'], 'Telefonom'), $day->addHours(2));

        $this->assertSame($practice['location']->id, $second->location_id);
    }

    public function test_other_tenant_bookings_do_not_consume_the_limit(): void
    {
        $a = $this->publicPractice();
        $b = $this->publicPractice();
        $a['location']->forceFill(['max_bookings_per_day' => 1])->save();
        $day = $this->tomorrowAt('10:00');

        $this->guest($b, $day);
        $this->guest($b, $day->addHour());

        $this->assertNotSame([], $this->freeSlots($a, $day));
    }

    public function test_service_overrides_minimum_notice_and_horizon(): void
    {
        $practice = $this->publicPractice();
        $start = $this->tomorrowAt('10:00');
        CarbonImmutable::setTestNow($start->subHours(20));
        $practice['location']->forceFill(['booking_min_notice_minutes' => 0, 'booking_max_advance_days' => 30])->save();

        $this->assertNotSame([], $this->freeSlots($practice, $start));

        $practice['service']->forceFill(['min_notice_minutes' => 48 * 60])->save();
        $this->assertSame([], $this->freeSlots($practice, $start), 'servis trazi 48 h najave');

        $practice['service']->forceFill(['min_notice_minutes' => null, 'max_advance_days' => 1])->save();
        $this->assertNotSame([], $this->freeSlots($practice, $start));
        $this->assertSame([], $this->freeSlots($practice, $start->addDays(3)), 'iza horizonta usluge');
    }

    public function test_buffer_after_pushes_the_next_offered_slot(): void
    {
        $practice = $this->publicPractice();
        $practice['service']->forceFill(['buffer_after_min' => 30])->save();
        $day = $this->tomorrowAt('10:00');

        $this->actAs($practice);
        $this->bookFor($practice, $this->makePatient($practice['organization'], 'Buffer'), $day);
        app(TenantContext::class)->forget();

        $starts = array_map(
            fn (array $slot): string => CarbonImmutable::parse($slot['starts_at'])->setTimezone('Europe/Sarajevo')->format('H:i'),
            $this->freeSlots($practice, $day->subHour(), until: $day->addHours(3)),
        );

        $this->assertNotContains('10:30', $starts, 'buffer poslije termina od 30 min zauzima 10:30');
        $this->assertContains('11:00', $starts);
    }

    /**
     * @return Practice
     */
    private function publicPractice(): array
    {
        $practice = $this->makeBookablePractice();
        $practice['location']->forceFill(['public_listed' => true, 'public_slug' => 'lim-'.Str::lower(Str::random(10)), 'booking_min_notice_minutes' => 0, 'booking_max_advance_days' => 90])->save();
        $practice['service']->forceFill(['public' => true, 'booking_mode' => BookingMode::Direct->value])->save();
        app(TenantContext::class)->forget();
        RateLimiter::clear('public-booking|127.0.0.1');

        return $practice;
    }

    /**
     * @param  Practice  $practice
     */
    private function makeOtherService(array $practice): Service
    {
        $service = $this->makeService($practice['organization'], ['name' => 'Druga usluga', 'duration_min' => 30]);
        $service->forceFill(['public' => true, 'booking_mode' => BookingMode::Direct->value])->save();
        app(TenantContext::class)->forget();

        return $service;
    }

    /**
     * @param  Practice  $practice
     */
    private function guest(array $practice, CarbonImmutable $start): Appointment
    {
        return app(PublicBookingService::class)->requestAsGuest($practice['location'], $practice['service'], $start->utc(), $practice['provider']->id, 'Gost Test', '+387 61 000 001');
    }

    /**
     * @param  Practice  $practice
     * @return list<array{starts_at: string, ends_at: string, provider_id: string, location_id: string, service_id: string}>
     */
    private function freeSlots(array $practice, CarbonImmutable $day, ?Service $service = null, ?CarbonImmutable $until = null): array
    {
        $from = $day->startOfDay();

        return app(SlotDiscoveryService::class)->publicFreeSlots($practice['location'], $service ?? $practice['service'], $from->utc(), ($until ?? $day->endOfDay())->utc());
    }
}
