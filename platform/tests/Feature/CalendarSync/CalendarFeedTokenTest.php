<?php

declare(strict_types=1);

namespace Tests\Feature\CalendarSync;

use App\Domain\CalendarSync\CalendarFeedTokenService;
use App\Filament\Practice\Resources\CalendarFeedTokens\CalendarFeedTokenResource;
use App\Filament\Practice\Resources\CalendarFeedTokens\Pages\ListCalendarFeedTokens;
use App\Models\CalendarFeedToken;
use App\Support\Authorization\Role;
use App\Support\Tenancy\TenantContext;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Feature\Filament\Support\PracticeSchedulingFixtures;
use Tests\TestCase;

/**
 * ICS feed po pruzaocu iza tajnog, opozivog tokena: hash u bazi, trenutan opoziv, ogranicen na biznis
 * koji je izdao token, bez podataka klijenta.
 *
 * @phpstan-import-type Practice from PracticeSchedulingFixtures
 */
final class CalendarFeedTokenTest extends TestCase
{
    use DatabaseTransactions;
    use PracticeSchedulingFixtures;

    public function test_token_is_stored_only_as_hash_and_feed_serves_confirmed_appointments(): void
    {
        [$practice, $plain, $token] = $this->issued();
        $this->bookFor($practice, $this->makePatient($practice['organization'], 'Tajni Klijent'), $this->tomorrowAt('10:00'));
        app(TenantContext::class)->forget();

        $this->assertSame(1, preg_match('/^[a-z0-9]{40}$/', $plain));
        $this->assertSame(hash('sha256', $plain), $token->token_hash);
        $this->assertNull(DB::table('calendar_feed_tokens')->where('token_hash', $plain)->first(), 'sirovi token se ne cuva');

        $response = $this->get('/kalendar/feed/'.$plain.'.ics')->assertOk();
        $body = (string) $response->getContent();
        $this->assertStringContainsString('text/calendar', (string) $response->headers->get('Content-Type'));
        $this->assertStringContainsString('BEGIN:VEVENT', $body);
        $this->assertStringContainsString($practice['service']->name, $body);
        $this->assertStringNotContainsString('Tajni Klijent', $body);
        $this->assertStringContainsString('noindex', (string) $response->headers->get('X-Robots-Tag'));

        app(TenantContext::class)->set($practice['organization']->id);
        $this->assertNotNull(CalendarFeedToken::query()->findOrFail($token->id)->last_used_at);
    }

    public function test_feed_is_limited_to_the_issuing_business_even_for_a_shared_provider(): void
    {
        [$a, $plain] = $this->issued();
        $b = $this->makeBookablePractice();
        $this->actAs($b);
        // Isti (globalni) pruzalac radi i u biznisu B.
        $engagementB = $this->makeEngagement($a['provider'], $b['organization'], $b['location']);
        // Svi dani u sedmici (kao u fixture-u): test ne smije zavisiti od dana kad se pokrece.
        for ($weekday = 0; $weekday <= 6; $weekday++) {
            $this->makeEngagementSchedule($engagementB, $b['location'], $weekday, '08:00:00', '16:00:00');
        }
        $this->bookFor(['engagement' => $engagementB, 'service' => $b['service'], 'location' => $b['location']] + $b, $this->makePatient($b['organization'], 'Klijent B'), $this->tomorrowAt('11:00'));
        $this->actAs($a);
        $this->bookFor($a, $this->makePatient($a['organization'], 'Klijent A'), $this->tomorrowAt('10:00'));
        app(TenantContext::class)->forget();

        $body = (string) $this->get('/kalendar/feed/'.$plain.'.ics')->assertOk()->getContent();

        $this->assertSame(1, substr_count($body, 'BEGIN:VEVENT'), 'samo termini biznisa koji je izdao token');
        $this->assertStringContainsString($a['service']->name, $body);
    }

    public function test_unknown_malformed_and_revoked_tokens_are_all_404_and_revocation_is_immediate(): void
    {
        [$practice, $plain, $token] = $this->issued();
        app(TenantContext::class)->forget();

        $this->get('/kalendar/feed/'.str_repeat('a', 40).'.ics')->assertNotFound();
        $this->get('/kalendar/feed/kratak.ics')->assertNotFound();
        $this->get('/kalendar/feed/'.$plain.'.ics')->assertOk();

        app(TenantContext::class)->set($practice['organization']->id);
        app(CalendarFeedTokenService::class)->revoke($token);
        app(TenantContext::class)->forget();

        $this->get('/kalendar/feed/'.$plain.'.ics')->assertNotFound();
    }

    public function test_panel_issues_and_revokes_tokens_and_roles_are_enforced(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('practice'));
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);

        Livewire::test(ListCalendarFeedTokens::class)
            ->callAction(TestAction::make('issue'), ['provider_id' => $practice['provider']->id, 'label' => 'Google'])
            ->assertNotified();

        $token = CalendarFeedToken::query()->firstOrFail();
        $this->assertSame($practice['provider']->id, $token->provider_id);

        Livewire::test(ListCalendarFeedTokens::class)
            ->assertCanSeeTableRecords([$token])
            ->callTableAction('revoke', $token);
        $this->assertNotNull($token->refresh()->revoked_at);

        $this->actAs($this->makeBookablePractice(Role::Dentist));
        $this->assertTrue(CalendarFeedTokenResource::canViewAny());
        $this->assertFalse(CalendarFeedTokenResource::canCreate());

        $other = $this->makeBookablePractice();
        $this->actAs($other);
        Livewire::test(ListCalendarFeedTokens::class)->assertCanNotSeeTableRecords([$token]);
    }

    /**
     * @return array{0: Practice, 1: string, 2: CalendarFeedToken}
     */
    private function issued(): array
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);
        [$token, $plain] = app(CalendarFeedTokenService::class)->issue($practice['provider'], 'Google', $practice['user']->id);

        return [$practice, $plain, $token];
    }
}
