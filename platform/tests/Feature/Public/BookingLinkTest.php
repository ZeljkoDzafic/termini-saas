<?php

declare(strict_types=1);

namespace Tests\Feature\Public;

use App\Domain\BookingChannels\BookingAttribution;
use App\Domain\BookingChannels\BookingLinkService;
use App\Domain\BookingChannels\BookingQrRenderer;
use App\Domain\Scheduling\PublicBookingService;
use App\Enums\BookingMode;
use App\Filament\Practice\Resources\BookingLinks\BookingLinkResource;
use App\Filament\Practice\Resources\BookingLinks\Pages\CreateBookingLink;
use App\Filament\Practice\Resources\BookingLinks\Pages\ListBookingLinks;
use App\Livewire\Public\BookAppointment;
use App\Models\Appointment;
use App\Models\BookingLink;
use App\Support\Authorization\Role;
use App\Support\Tenancy\TenantContext;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Feature\Filament\Support\PracticeSchedulingFixtures;
use Tests\TestCase;

/**
 * Kratki link i QR kod za online zakazivanje (po lokaciji i usluzi) sa UTM pracenjem izvora.
 *
 * @phpstan-import-type Practice from PracticeSchedulingFixtures
 */
final class BookingLinkTest extends TestCase
{
    use DatabaseTransactions;
    use PracticeSchedulingFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel(Filament::getPanel('practice'));
        RateLimiter::clear('public');
    }

    public function test_short_link_redirects_to_booking_page_with_utm_and_counts_clicks(): void
    {
        $practice = $this->publicPractice();
        $link = $this->link($practice, ['utm_source' => 'instagram', 'utm_medium' => 'bio', 'utm_campaign' => 'zima 2026'], withService: true);

        $response = $this->get('/r/'.$link->code);

        $response->assertRedirect();
        $target = (string) $response->headers->get('Location');
        $this->assertStringContainsString('/biznisi/'.$practice['location']->public_slug.'/zakazi', $target);
        $this->assertStringContainsString('usluga='.$practice['service']->id, $target);
        $this->assertStringContainsString('utm_source=instagram', $target);
        $this->assertStringContainsString('bl='.$link->code, $target);
        $response->assertHeader('Cache-Control', 'no-store, private');

        $this->get('/r/'.$link->code);
        $this->assertSame(2, $this->fresh($practice, $link)->click_count);
        $this->assertNotNull($this->fresh($practice, $link)->last_clicked_at);
    }

    public function test_unknown_inactive_or_unlisted_links_return_the_same_404(): void
    {
        $practice = $this->publicPractice();
        $link = $this->link($practice);

        $this->get('/r/zzzzzzzz')->assertNotFound();
        $this->get('/r/NOT-A-CODE')->assertNotFound();

        $link->forceFill(['active' => false])->save();
        $this->get('/r/'.$link->code)->assertNotFound();

        $link->forceFill(['active' => true])->save();
        $practice['location']->forceFill(['public_listed' => false])->save();
        $this->get('/r/'.$link->code)->assertNotFound();
    }

    public function test_qr_is_an_svg_of_the_short_link(): void
    {
        $practice = $this->publicPractice();
        $link = $this->link($practice);

        $svg = app(BookingQrRenderer::class)->svg(BookingLinkService::shortUrl($link), xmlHeader: true);

        $this->assertNotNull($svg);
        $this->assertStringContainsString('<svg', $svg);
        $this->assertStringStartsWith('<?xml', $svg);
    }

    public function test_booking_through_link_records_source_and_other_locations_code_is_ignored(): void
    {
        $practice = $this->publicPractice();
        $other = $this->publicPractice();
        $link = $this->link($practice, ['utm_source' => 'instagram']);
        $foreign = $this->link($other);
        $start = $this->tomorrowAt('10:00');

        $first = app(PublicBookingService::class)->requestAsGuest(
            $practice['location'], $practice['service'], $start->utc(), $practice['provider']->id, 'Gost Link', '+387 61 000 002',
            new BookingAttribution($link->code, ['source' => 'instagram', 'medium' => 'bio']),
        );
        $second = app(PublicBookingService::class)->requestAsGuest(
            $practice['location'], $practice['service'], $start->addHour()->utc(), $practice['provider']->id, 'Gost Tudji', '+387 61 000 003',
            new BookingAttribution($foreign->code, ['source' => 'x']),
        );

        $this->actAs($practice);
        $stored = Appointment::query()->findOrFail($first->id);
        $this->assertSame($link->id, $stored->booking_link_id);
        $this->assertEqualsCanonicalizing(['source' => 'instagram', 'medium' => 'bio'], $stored->utm ?? []);
        $this->assertNull(Appointment::query()->findOrFail($second->id)->booking_link_id, 'kod tudje lokacije se ignorise');
        $this->assertSame(1, BookingLink::query()->withCount('appointments')->findOrFail($link->id)->appointments_count);
    }

    public function test_booking_page_captures_attribution_from_the_url(): void
    {
        $practice = $this->publicPractice();

        $component = Livewire::withQueryParams(['utm_source' => 'instagram', 'bl' => 'abcd1234', 'utm_medium' => '<x>'])
            ->test(BookAppointment::class, ['slug' => (string) $practice['location']->public_slug]);

        $this->assertInstanceOf(Testable::class, $component);
        $component->assertSet('attribution', ['link' => 'abcd1234', 'utm' => ['source' => 'instagram']]);
    }

    public function test_attribution_from_query_drops_malformed_values(): void
    {
        $a = BookingAttribution::fromQuery(['utm_source' => 'ok_value', 'utm_medium' => '<script>', 'utm_campaign' => str_repeat('a', 101), 'bl' => 'ab']);

        $this->assertSame(['source' => 'ok_value'], $a->utm);
        $this->assertNull($a->linkCode);
        $this->assertTrue(BookingAttribution::fromQuery([])->isEmpty());
    }

    public function test_panel_creates_link_with_server_generated_code_and_roles_are_enforced(): void
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);

        Livewire::test(CreateBookingLink::class)
            ->fillForm(['label' => 'Izlog', 'location_id' => $practice['location']->id, 'utm_source' => 'qr', 'utm_medium' => 'print'])
            ->call('create')
            ->assertHasNoFormErrors();

        $link = BookingLink::query()->firstOrFail();
        $this->assertSame($practice['organization']->id, $link->organization_id);
        $this->assertSame(1, preg_match('/^[a-z0-9]{8}$/', $link->code));

        Livewire::test(CreateBookingLink::class)
            ->fillForm(['label' => 'Los', 'location_id' => $practice['location']->id, 'utm_source' => '<b>'])
            ->call('create')
            ->assertHasFormErrors(['utm_source']);

        Livewire::test(ListBookingLinks::class)->assertCanSeeTableRecords([$link])->callTableAction('qr', $link)->assertOk();

        $this->actAs($this->makeBookablePractice(Role::Dentist));
        $this->assertTrue(BookingLinkResource::canViewAny());
        $this->assertFalse(BookingLinkResource::canCreate());
    }

    public function test_other_tenant_cannot_see_the_link_in_its_panel(): void
    {
        $a = $this->makeBookablePractice();
        $this->actAs($a);
        $link = app(BookingLinkService::class)->create($a['location'], null, 'Moj');

        $b = $this->makeBookablePractice();
        $this->actAs($b);

        $this->assertSame(0, BookingLink::query()->count());
        Livewire::test(ListBookingLinks::class)->assertCanNotSeeTableRecords([$link]);
    }

    /**
     * @return Practice
     */
    private function publicPractice(): array
    {
        $practice = $this->makeBookablePractice();
        $practice['location']->forceFill(['public_listed' => true, 'active' => true, 'public_slug' => 'lnk-'.Str::lower(Str::random(10)), 'booking_min_notice_minutes' => 0, 'booking_max_advance_days' => 90])->save();
        $practice['service']->forceFill(['public' => true, 'booking_mode' => BookingMode::Direct->value])->save();
        app(TenantContext::class)->forget();
        RateLimiter::clear('public-booking|127.0.0.1');

        return $practice;
    }

    /**
     * @param  Practice  $practice
     * @param  array<string, string>  $utm
     */
    private function link(array $practice, array $utm = [], bool $withService = false): BookingLink
    {
        return app(TenantContext::class)->runFor($practice['organization']->id, fn (): BookingLink => app(BookingLinkService::class)->create(
            $practice['location'],
            $withService ? $practice['service'] : null,
            'Test link',
            ['source' => $utm['utm_source'] ?? null, 'medium' => $utm['utm_medium'] ?? null, 'campaign' => $utm['utm_campaign'] ?? null],
        ));
    }

    /**
     * @param  Practice  $practice
     */
    private function fresh(array $practice, BookingLink $link): BookingLink
    {
        return app(TenantContext::class)->runFor($practice['organization']->id, fn (): BookingLink => BookingLink::query()->findOrFail($link->id));
    }
}
