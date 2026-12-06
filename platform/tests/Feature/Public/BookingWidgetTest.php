<?php

declare(strict_types=1);

namespace Tests\Feature\Public;

use App\Livewire\Public\BookAppointment;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Feature\Filament\Support\PracticeSchedulingFixtures;
use Tests\TestCase;

/**
 * Spec 002 PX-19 — widget za sajt ordinacije i sigurnosna zaglavlja.
 *
 * @phpstan-import-type Practice from PracticeSchedulingFixtures
 */
final class BookingWidgetTest extends TestCase
{
    use DatabaseTransactions;
    use PracticeSchedulingFixtures;

    /**
     * @return Practice
     */
    private function widgetPractice(): array
    {
        $practice = $this->makeBookablePractice();
        $practice['location']->forceFill([
            'public_listed' => true,
            'public_slug' => 'widget-'.substr((string) $practice['location']->id, 0, 8),
            'widget_origins' => ['https://osmijeh.example'],
        ])->save();
        $practice['service']->forceFill(['public' => true])->save();
        app(TenantContext::class)->forget();
        Cache::flush();

        return $practice;
    }

    public function test_registered_site_can_read_services_and_free_times(): void
    {
        $practice = $this->widgetPractice();

        $response = $this->getJson('/public/widget/'.$practice['location']->public_slug.'?lang=en', ['Origin' => 'https://osmijeh.example'])
            ->assertOk()
            ->assertHeader('Access-Control-Allow-Origin', 'https://osmijeh.example')
            ->assertJsonPath('labels.title', 'Book online')
            ->assertJsonPath('services.0.name', $practice['service']->name);

        $time = $response->json('services.0.times.0.url');
        $this->assertIsString($time);
        $this->assertStringContainsString('/ordinacije/'.$practice['location']->public_slug.'/zakazi?', $time);
    }

    public function test_unregistered_site_gets_no_cors_permission(): void
    {
        $practice = $this->widgetPractice();

        $this->getJson('/public/widget/'.$practice['location']->public_slug, ['Origin' => 'https://napadac.example'])
            ->assertOk()
            ->assertHeaderMissing('Access-Control-Allow-Origin');
    }

    public function test_unlisted_location_is_not_found(): void
    {
        $this->getJson('/public/widget/ne-postoji')->assertNotFound();
    }

    public function test_widget_link_preselects_service_day_and_time(): void
    {
        $practice = $this->widgetPractice();
        $start = $this->tomorrowAt('10:00');
        $slot = $practice['provider']->id.'|'.$start->utc()->toIso8601String();

        $component = Livewire::withQueryParams(['usluga' => $practice['service']->id, 'datum' => $start->toDateString(), 'termin' => $slot])
            ->test(BookAppointment::class, ['slug' => $practice['location']->public_slug]);
        $this->assertInstanceOf(Testable::class, $component);

        $component->assertSet('serviceId', $practice['service']->id);
        $component->assertSet('date', $start->toDateString());
        $component->assertSet('slot', $slot);
    }

    public function test_pages_cannot_be_framed_by_other_sites(): void
    {
        $this->get('/')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->assertStringContainsString("frame-ancestors 'self'", (string) $this->get('/practice/login')->headers->get('Content-Security-Policy'));
    }
}
