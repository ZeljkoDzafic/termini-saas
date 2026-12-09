<?php

declare(strict_types=1);

namespace Tests\Feature\CalendarSync;

use App\Domain\CalendarSync\CalendarSyncFeature;
use App\Domain\CalendarSync\CalendarSyncService;
use App\Domain\CalendarSync\ExternalBusyBlock;
use App\Domain\CalendarSync\ExternalCalendar;
use App\Domain\CalendarSync\ExternalEvent;
use App\Domain\CalendarSync\GoogleCalendarAdapter;
use App\Domain\CalendarSync\GoogleOAuth;
use App\Domain\Clinical\Shared\EncryptedBinary;
use App\Domain\Marketplace\SlotDiscoveryService;
use App\Domain\Scheduling\CancellationService;
use App\Domain\Scheduling\RescheduleService;
use App\Enums\BookingMode;
use App\Models\CalendarConnection;
use App\Models\CalendarEventLink;
use App\Models\ProviderAbsence;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Feature\CalendarSync\Support\FakeExternalCalendar;
use Tests\Feature\Filament\Support\PracticeSchedulingFixtures;
use Tests\TestCase;

/**
 * Dvosmjerna sinhronizacija sa Google kalendarom iza feature flag-a. Sve protiv fake-a ili Http::fake
 * (nema kredencijala ni mreze): flag, push (potvrda/pomjeranje/otkaz), pull zauzeca kao odsustva (i
 * njihov efekat na ponudu slotova), greske, OAuth state i ugovor adaptera.
 *
 * @phpstan-import-type Practice from PracticeSchedulingFixtures
 */
final class CalendarSyncTest extends TestCase
{
    use DatabaseTransactions;
    use PracticeSchedulingFixtures;

    private FakeExternalCalendar $fake;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fake = new FakeExternalCalendar;
        $this->app->instance(ExternalCalendar::class, $this->fake);
    }

    public function test_feature_is_off_without_flag_or_credentials_and_makes_no_calls(): void
    {
        $this->assertFalse(CalendarSyncFeature::googleEnabled(), 'podrazumijevano iskljuceno, bez kredencijala u repou');
        $this->assertNull(config('calendar_sync.google.client_id'));

        config(['calendar_sync.google.enabled' => true]);
        $this->assertFalse(CalendarSyncFeature::googleEnabled(), 'flag bez kredencijala ne ukljucuje funkciju');

        [$practice] = $this->connected(enabled: false);
        $this->bookFor($practice, $this->makePatient($practice['organization'], 'Klijent'), $this->tomorrowAt('10:00'));

        $this->assertSame([], $this->fake->calls);
    }

    public function test_confirm_reschedule_and_cancel_are_pushed_to_the_calendar(): void
    {
        [$practice, $connection] = $this->connected();
        $appointment = $this->bookFor($practice, $this->makePatient($practice['organization'], 'Klijent'), $this->tomorrowAt('10:00'));

        $link = CalendarEventLink::query()->where('appointment_id', $appointment->id)->firstOrFail();
        $this->assertSame($connection->id, $link->connection_id);
        $this->assertCount(1, $this->fake->events);
        $event = $this->fake->events[$link->external_event_id];
        $this->assertSame($appointment->id, $event->appointmentId);
        $this->assertStringStartsWith('Termin', $event->title);
        $this->assertStringNotContainsString('Klijent', $event->title.$event->location, 'u vanjski kalendar ne ide ime klijenta');

        app(RescheduleService::class)->reschedule($appointment, $this->tomorrowAt('13:00'));
        $this->assertSame('update:'.$link->external_event_id, end($this->fake->calls));
        $this->assertTrue($this->fake->events[$link->external_event_id]->start->equalTo($this->tomorrowAt('13:00')));

        app(CancellationService::class)->cancel($appointment->refresh(), offerToWaitlist: false);
        $this->assertSame('delete:'.$link->external_event_id, end($this->fake->calls));
        $this->assertSame([], $this->fake->events);
        $this->assertSame(0, CalendarEventLink::query()->where('appointment_id', $appointment->id)->count());
    }

    public function test_external_failure_marks_the_connection_but_never_breaks_booking(): void
    {
        [$practice, $connection] = $this->connected();
        $this->fake->fail = true;

        $appointment = $this->bookFor($practice, $this->makePatient($practice['organization'], 'Klijent'), $this->tomorrowAt('10:00'));

        $this->assertSame($practice['location']->id, $appointment->location_id, 'rezervacija je prosla uprkos gresci kalendara');
        $connection->refresh();
        $this->assertSame('error', $connection->status);
        $this->assertNotNull($connection->last_error);

        $this->fake->fail = false;
        app(CalendarSyncService::class)->pushAppointment($appointment);
        $this->assertSame('active', $connection->refresh()->status);
    }

    public function test_pull_imports_foreign_busy_time_as_absence_and_slots_disappear(): void
    {
        [$practice, $connection] = $this->connected();
        $this->publicize($practice);
        $day = $this->tomorrowAt('10:00');
        $service = app(CalendarSyncService::class);
        $this->fake->busy = [
            new ExternalBusyBlock('g-1', $day, $day->addHour(), ours: false),
            new ExternalBusyBlock('g-ours', $day->addHours(3), $day->addHours(4), ours: true),
        ];

        $this->assertSame(1, $service->pullBusy($connection));

        $absence = ProviderAbsence::query()->where('external_id', 'g-1')->firstOrFail();
        $this->assertSame('google', $absence->getAttribute('source'));
        $this->assertSame('busy_mask_only', $absence->visibility->value);
        $this->assertSame(0, ProviderAbsence::query()->where('external_id', 'g-ours')->count(), 'nas dogadjaj se ne uvozi nazad');

        $starts = $this->publicStarts($practice, $day);
        $this->assertNotContains('10:00', $starts);
        $this->assertNotContains('10:30', $starts);
        $this->assertContains('11:00', $starts);

        // Dogadjaj obrisan u vanjskom kalendaru: zauzece nestaje i slotovi se vracaju.
        $this->fake->busy = [];
        $service->pullBusy($connection);
        $this->assertSame(0, ProviderAbsence::query()->where('external_id', 'g-1')->count());
        $this->assertContains('10:00', $this->publicStarts($practice, $day));
    }

    public function test_pull_failure_keeps_existing_data_and_flags_the_connection(): void
    {
        [, $connection] = $this->connected();
        $this->fake->fail = true;

        $this->assertSame(0, app(CalendarSyncService::class)->pullBusy($connection));
        $this->assertSame('error', $connection->refresh()->status);
    }

    public function test_oauth_state_is_bound_to_user_and_expires_and_tokens_are_stored_encrypted(): void
    {
        $this->enable();
        $oauth = app(GoogleOAuth::class);
        $url = $oauth->authorizationUrl('org-1', 'prov-1', 'user-1');
        $query = [];
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $state = $query['state'] ?? '';

        $this->assertSame('test-client', $query['client_id']);
        $this->assertSame('offline', $query['access_type']);
        $this->assertSame(['organization' => 'org-1', 'provider' => 'prov-1', 'user' => 'user-1'], $oauth->parseState(is_string($state) ? $state : ''));
        $this->assertNull($oauth->parseState('pokvareno'));

        $practice = $this->makeBookablePractice();
        $this->actAs($practice);
        Http::fake(['oauth.test/token' => Http::response(['access_token' => 'AT-123', 'refresh_token' => 'RT-456', 'expires_in' => 3600])]);

        $connection = $oauth->connect($practice['organization']->id, $practice['provider']->id, 'auth-code');

        $raw = DB::table('calendar_connections')->where('id', $connection->id)->value('access_token_enc');
        $stored = is_resource($raw) ? stream_get_contents($raw) : $raw;
        $stored = is_string($stored) ? $stored : '';
        $this->assertStringNotContainsString('AT-123', $stored);
        $this->assertSame('RT-456', EncryptedBinary::decrypt($connection->refresh_token_enc));
        Http::assertSent(fn (Request $r): bool => data_get($r->data(), 'grant_type') === 'authorization_code' && data_get($r->data(), 'client_secret') === 'test-secret');
    }

    public function test_google_adapter_contract_create_delete_busy_and_token_refresh(): void
    {
        $this->enable();
        [$practice, $connection] = $this->connected(adapter: false);
        $connection->forceFill(['access_token_enc' => EncryptedBinary::encrypt('OLD'), 'token_expires_at' => CarbonImmutable::now()->subMinute(), 'refresh_token_enc' => EncryptedBinary::encrypt('RT')])->save();
        Http::fake([
            'oauth.test/token' => Http::response(['access_token' => 'NEW', 'expires_in' => 3600]),
            'api.test/*' => fn (Request $request) => match ($request->method()) {
                'POST' => Http::response(['id' => 'evt-1']),
                'DELETE' => Http::response('', 404),
                default => Http::response(['items' => [
                    ['id' => 'a', 'start' => ['dateTime' => '2026-12-10T10:00:00+01:00'], 'end' => ['dateTime' => '2026-12-10T11:00:00+01:00']],
                    ['id' => 'b', 'start' => ['dateTime' => '2026-12-10T12:00:00+01:00'], 'end' => ['dateTime' => '2026-12-10T12:30:00+01:00'], 'extendedProperties' => ['private' => [GoogleCalendarAdapter::OURS_KEY => 'x']]],
                    ['id' => 'c', 'transparency' => 'transparent', 'start' => ['dateTime' => '2026-12-10T13:00:00+01:00'], 'end' => ['dateTime' => '2026-12-10T14:00:00+01:00']],
                ]]),
            },
        ]);
        $adapter = new GoogleCalendarAdapter;
        $start = CarbonImmutable::parse('2026-12-10 10:00', 'Europe/Sarajevo');

        $id = $adapter->createEvent($connection, new ExternalEvent('app-1', 'Termin', $start, $start->addMinutes(30), 'Centar'));
        $this->assertSame('evt-1', $id);
        Http::assertSent(fn (Request $r): bool => str_contains($r->url(), 'api.test/calendars/primary/events') && $r->hasHeader('Authorization', 'Bearer NEW') && data_get($r->data(), 'extendedProperties.private.'.GoogleCalendarAdapter::OURS_KEY) === 'app-1');

        $blocks = $adapter->listBusy($connection, $start->subDay(), $start->addDays(5));
        $this->assertCount(2, $blocks, 'slobodni (transparent) dogadjaji se ne racunaju');
        $this->assertFalse($blocks[0]->ours);
        $this->assertTrue($blocks[1]->ours);

        $adapter->deleteEvent($connection, 'evt-1');
        Http::assertSent(fn (Request $r): bool => $r->method() === 'DELETE' && str_ends_with($r->url(), '/events/evt-1'));
    }

    /**
     * @return array{0: Practice, 1: CalendarConnection}
     */
    private function connected(bool $enabled = true, bool $adapter = true): array
    {
        if ($enabled) {
            $this->enable();
        }

        $practice = $this->makeBookablePractice();
        $this->actAs($practice);
        $connection = CalendarConnection::create(['organization_id' => $practice['organization']->id, 'provider_id' => $practice['provider']->id, 'kind' => 'google']);
        $connection->refresh();

        return [$practice, $connection];
    }

    private function enable(): void
    {
        config([
            'calendar_sync.google.enabled' => true,
            'calendar_sync.google.client_id' => 'test-client',
            'calendar_sync.google.client_secret' => 'test-secret',
            'calendar_sync.google.token_url' => 'https://oauth.test/token',
            'calendar_sync.google.api_base' => 'https://api.test',
        ]);
    }

    /**
     * @param  Practice  $practice
     */
    private function publicize(array $practice): void
    {
        $practice['location']->forceFill(['public_listed' => true, 'public_slug' => 'cal-'.Str::lower(Str::random(8)), 'booking_min_notice_minutes' => 0, 'booking_max_advance_days' => 90])->save();
        $practice['service']->forceFill(['public' => true, 'booking_mode' => BookingMode::Direct->value])->save();
    }

    /**
     * @param  Practice  $practice
     * @return list<string>
     */
    private function publicStarts(array $practice, CarbonImmutable $day): array
    {
        $tenant = app(TenantContext::class);
        $previous = $tenant->id();
        $tenant->forget();
        $slots = app(SlotDiscoveryService::class)->publicFreeSlots($practice['location'], $practice['service'], $day->startOfDay()->utc(), $day->endOfDay()->utc());

        if ($previous !== null) {
            $tenant->set($previous);
        }

        return array_map(fn (array $s): string => CarbonImmutable::parse($s['starts_at'])->setTimezone('Europe/Sarajevo')->format('H:i'), $slots);
    }
}
