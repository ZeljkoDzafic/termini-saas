<?php

declare(strict_types=1);

namespace Tests\Feature\Public;

use App\Domain\Marketplace\SlotDiscoveryService;
use App\Domain\Scheduling\PublicBookingService;
use App\Domain\Scheduling\SlotNoLongerAvailableException;
use App\Enums\BookingMode;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Feature\Filament\Support\PracticeSchedulingFixtures;
use Tests\TestCase;

/**
 * Pravila online rezervacije po lokaciji (spec 003 T-03, preneseno iz Termini MVP-a): minimalna
 * najava i najvise dana unaprijed vaze za svaki javni kanal (stranica, vidzet, API), jer svi idu
 * kroz SlotDiscoveryService::publicFreeSlots(), a server ih ponovo provjerava pri rezervaciji.
 *
 * @phpstan-import-type Practice from PracticeSchedulingFixtures
 */
final class BookingRulesTest extends TestCase
{
    use DatabaseTransactions;
    use PracticeSchedulingFixtures;

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_slots_inside_minimum_notice_are_not_offered_or_bookable(): void
    {
        $practice = $this->publicPractice();
        $start = $this->tomorrowAt('10:00');
        // Sutra u 10:00 je 20 h od "sada"; pravilo trazi 48 h najave.
        CarbonImmutable::setTestNow($start->subHours(20));
        $practice['location']->forceFill(['booking_min_notice_minutes' => 48 * 60])->save();

        $slots = app(SlotDiscoveryService::class)->publicFreeSlots($practice['location'], $practice['service'], $start->subHour()->utc(), $start->addHours(2)->utc());
        $this->assertSame([], $slots);

        $this->expectException(SlotNoLongerAvailableException::class);
        app(PublicBookingService::class)->requestAsGuest($practice['location'], $practice['service'], $start->utc(), $practice['provider']->id, 'Gost Test', '+387 61 000 001');
    }

    public function test_slots_beyond_max_advance_days_are_not_offered(): void
    {
        $practice = $this->publicPractice();
        $start = $this->tomorrowAt('10:00');
        CarbonImmutable::setTestNow($start->subDays(3));
        $practice['location']->forceFill(['booking_min_notice_minutes' => 0, 'booking_max_advance_days' => 2])->save();

        $slots = app(SlotDiscoveryService::class)->publicFreeSlots($practice['location'], $practice['service'], $start->subHour()->utc(), $start->addHours(2)->utc());
        $this->assertSame([], $slots);

        $practice['location']->forceFill(['booking_max_advance_days' => 5])->save();
        $slots = app(SlotDiscoveryService::class)->publicFreeSlots($practice['location'], $practice['service'], $start->subHour()->utc(), $start->addHours(2)->utc());
        $this->assertNotSame([], $slots);
    }

    public function test_window_defaults_match_previous_hardcoded_rule(): void
    {
        $practice = $this->publicPractice();
        $now = CarbonImmutable::parse('2026-12-09 08:00:00', 'UTC');

        [$earliest, $latest] = SlotDiscoveryService::bookingWindow($practice['location']->fresh() ?? $practice['location'], $now);

        $this->assertTrue($earliest->equalTo($now->addMinutes(30)));
        $this->assertTrue($latest->greaterThan($now->addDays(89)));
    }

    /**
     * @return Practice
     */
    private function publicPractice(): array
    {
        $practice = $this->makeBookablePractice();
        $practice['location']->forceFill(['public_listed' => true, 'public_slug' => 'rules-'.substr((string) $practice['location']->id, 0, 8)])->save();
        $practice['service']->forceFill(['public' => true, 'booking_mode' => BookingMode::Direct->value])->save();
        app(TenantContext::class)->forget();
        RateLimiter::clear('public-booking|127.0.0.1');

        return $practice;
    }
}
