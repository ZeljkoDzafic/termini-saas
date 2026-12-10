<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Domain\Clinical\Shared\EncryptedBinary;
use App\Domain\Crm\BirthdayGreetingService;
use App\Domain\Crm\ClientBookingGuard;
use App\Domain\Crm\ClientNoteService;
use App\Domain\Crm\ClientSegmentResolver;
use App\Domain\Crm\ClientTagService;
use App\Domain\Crm\CrmSettingsRepository;
use App\Domain\Crm\InsufficientLoyaltyPointsException;
use App\Domain\Crm\LoyaltyService;
use App\Domain\Crm\OnlineBookingBlockedException;
use App\Domain\Messaging\ClientMessageSender;
use App\Domain\Notifications\Marketing\MarketingConsentService;
use App\Domain\Scheduling\AppointmentLifecycleService;
use App\Domain\Scheduling\NoShowService;
use App\Domain\Scheduling\PublicBookingService;
use App\Enums\BookingMode;
use App\Events\LoyaltyPointsRedeemed;
use App\Models\ClientNote;
use App\Models\ClientSegment;
use App\Models\ClientTag;
use App\Models\LoyaltyLedgerEntry;
use App\Models\MarketingConsent;
use App\Models\Organization;
use App\Models\OrganizationPatientRecord;
use App\Models\PatientIdentity;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Feature\Crm\Support\RecordingClientMessageSender;
use Tests\Feature\Filament\Support\PracticeSchedulingFixtures;
use Tests\TestCase;

/**
 * CRM klijenata: oznake, bilješke, lojalnost, nedolasci sa blokadom, segmenti i rođendanske čestitke.
 *
 * @phpstan-import-type Practice from PracticeSchedulingFixtures
 */
final class ClientCrmTest extends TestCase
{
    use DatabaseTransactions;
    use PracticeSchedulingFixtures;

    public function test_completed_visit_counts_and_awards_points_once(): void
    {
        [$practice, $record] = $this->clientWithRecord();
        app(CrmSettingsRepository::class)->forOrganization($practice['organization']->id)->forceFill(['loyalty_enabled' => true, 'loyalty_points_per_visit' => 15])->save();

        $appointment = $this->bookFor($practice, $this->patientOf($record), $this->tomorrowAt('10:00'));
        $lifecycle = app(AppointmentLifecycleService::class);
        $lifecycle->checkIn($appointment);
        $lifecycle->complete($appointment);

        $record->refresh();
        $this->assertSame(1, $record->visit_count);
        $this->assertNotNull($record->last_visit_at);
        $this->assertSame(15, $record->loyalty_points);

        // Ponovna dodjela za isti termin ne dupla bodove (jedinstven indeks + provjera).
        $this->assertNull(app(LoyaltyService::class)->awardVisit($appointment));
        $this->assertSame(15, $record->refresh()->loyalty_points);
    }

    public function test_loyalty_is_off_by_default_and_redeem_is_bounded_and_emits_hook_event(): void
    {
        [$practice, $record] = $this->clientWithRecord();
        $appointment = $this->bookFor($practice, $this->patientOf($record), $this->tomorrowAt('10:00'));
        $loyalty = app(LoyaltyService::class);

        $this->assertNull($loyalty->awardVisit($appointment), 'program je podrazumijevano iskljucen');

        $loyalty->award($record, 50, 'manual', 'poklon');
        Event::fake([LoyaltyPointsRedeemed::class]);
        $loyalty->redeem($record, 30);
        $this->assertSame(20, $record->refresh()->loyalty_points);
        Event::assertDispatched(LoyaltyPointsRedeemed::class, fn (LoyaltyPointsRedeemed $e): bool => $e->points === 30 && $e->patientIdentityId === $record->patient_identity_id);

        $this->expectException(InsufficientLoyaltyPointsException::class);
        $loyalty->redeem($record, 21);
    }

    public function test_loyalty_ledger_is_append_only(): void
    {
        [, $record] = $this->clientWithRecord();
        $entry = app(LoyaltyService::class)->award($record, 10, 'manual');

        $this->expectException(QueryException::class);
        DB::table('loyalty_ledger')->where('id', $entry->id)->update(['points' => 999]);
    }

    public function test_no_shows_are_recorded_and_threshold_blocks_online_booking_but_staff_can_unblock(): void
    {
        [$practice, $record] = $this->clientWithRecord();
        app(CrmSettingsRepository::class)->forOrganization($practice['organization']->id)->forceFill(['no_show_block_threshold' => 2])->save();
        $patient = $this->patientOf($record);

        $first = $this->bookFor($practice, $patient, $this->tomorrowAt('09:00'));
        app(NoShowService::class)->markNoShow($first);
        $this->assertSame(1, $record->refresh()->no_show_count);
        $this->assertFalse($record->online_booking_blocked, 'ispod praga: samo evidencija');
        $this->assertSame(['no_shows' => 1, 'blocked' => false], app(ClientBookingGuard::class)->warningFor($patient->id));

        $second = $this->bookFor($practice, $patient, $this->tomorrowAt('11:00'));
        app(NoShowService::class)->markNoShow($second);
        $record->refresh();
        $this->assertTrue($record->online_booking_blocked);
        $this->assertSame('auto:no_show', $record->booking_block_reason);

        $this->publicize($practice);
        try {
            app(PublicBookingService::class)->book($practice['location'], $practice['service'], $this->tomorrowAt('13:00')->utc(), $practice['provider']->id, $patient);
            $this->fail('blokiran klijent ne smije zakazati online');
        } catch (OnlineBookingBlockedException) {
            $this->addToAssertionCount(1);
        }

        // Osoblje i dalje moze upisati termin (telefon/recepcija), i moze ukinuti blokadu.
        $this->actAs($practice);
        $this->assertSame($patient->id, $this->bookFor($practice, $patient, $this->tomorrowAt('13:00'))->patient_identity_id);
        $record->forceFill(['online_booking_blocked' => false, 'booking_block_reason' => null])->save();
        $this->assertFalse(app(ClientBookingGuard::class)->isBlocked($patient->id));
    }

    public function test_without_threshold_no_show_never_blocks(): void
    {
        [$practice, $record] = $this->clientWithRecord();
        $patient = $this->patientOf($record);

        foreach (['09:00', '10:00', '11:00'] as $time) {
            app(NoShowService::class)->markNoShow($this->bookFor($practice, $patient, $this->tomorrowAt($time)));
        }

        $this->assertSame(3, $record->refresh()->no_show_count);
        $this->assertFalse($record->online_booking_blocked);
    }

    public function test_tags_sync_ignores_other_tenants_tags_and_notes_are_encrypted(): void
    {
        [$practice, $record] = $this->clientWithRecord();
        $mine = app(ClientTagService::class)->create('VIP', 'success');

        $other = $this->makeBookablePractice();
        $foreign = app(TenantContext::class)->runFor($other['organization']->id, fn (): ClientTag => ClientTag::create(['organization_id' => $other['organization']->id, 'name' => 'Tudja']));
        $this->actAs($practice);

        app(ClientTagService::class)->sync($record, [$mine->id, $foreign->id]);
        $this->assertSame([$mine->id], app(ClientTagService::class)->tagIdsFor($record));

        app(ClientTagService::class)->sync($record, []);
        $this->assertSame([], app(ClientTagService::class)->tagIdsFor($record));

        $note = app(ClientNoteService::class)->add($record, 'Alergična na amonijak', $practice['user']->id, pinned: true);
        $raw = DB::table('client_notes')->where('id', $note->id)->value('body_enc');
        $stored = is_resource($raw) ? stream_get_contents($raw) : $raw;
        $this->assertStringNotContainsString('amonijak', is_string($stored) ? $stored : '');
        $this->assertSame('Alergična na amonijak', ClientNote::query()->findOrFail($note->id)->body());
    }

    public function test_segments_filter_by_tags_visits_inactivity_no_shows_and_consent(): void
    {
        [$practice, $a] = $this->clientWithRecord();
        $b = $this->recordFor($practice, 'B');
        $c = $this->recordFor($practice, 'C');
        $vip = app(ClientTagService::class)->create('VIP');
        app(ClientTagService::class)->sync($a, [$vip->id]);
        $a->forceFill(['visit_count' => 5, 'last_visit_at' => now()->subDays(10), 'marketing_opt_in' => true])->save();
        $b->forceFill(['visit_count' => 1, 'last_visit_at' => now()->subDays(200), 'no_show_count' => 2, 'marketing_opt_in' => true])->save();
        $c->forceFill(['visit_count' => 0])->save();
        $resolver = app(ClientSegmentResolver::class);

        $this->assertSame([$a->id], $this->segmentIds($resolver, ['tags_any' => [$vip->id]]));
        $this->assertSame([$a->id], $this->segmentIds($resolver, ['min_visits' => 3]));
        $this->assertEqualsCanonicalizing([$b->id, $c->id], $this->segmentIds($resolver, ['inactive_days' => 90]));
        $this->assertSame([$b->id], $this->segmentIds($resolver, ['min_no_shows' => 1]));
        $this->assertEqualsCanonicalizing([$a->id, $b->id], $this->segmentIds($resolver, ['marketing_only' => true]));
        $this->assertSame([$b->id], $this->segmentIds($resolver, ['inactive_days' => 90, 'marketing_only' => true]));
        $this->assertSame([], $this->segmentIds($resolver, ['tags_all' => [$vip->id], 'min_no_shows' => 1]));
    }

    public function test_segment_with_empty_rules_is_stored_as_a_json_object(): void
    {
        [$practice, $record] = $this->clientWithRecord();
        $segment = ClientSegment::create(['organization_id' => $practice['organization']->id, 'name' => 'Svi', 'rules' => []]);

        $this->assertSame('object', DB::table('client_segments')->where('id', $segment->id)->selectRaw('jsonb_typeof(rules) as t')->value('t'));
        $this->assertSame([], ClientSegment::query()->findOrFail($segment->id)->rules);
        $this->assertSame([$record->id], $this->segmentIds(app(ClientSegmentResolver::class), ClientSegment::query()->findOrFail($segment->id)->rules));
    }

    public function test_birthday_greeting_goes_only_to_opted_in_clients_once_a_year_with_bonus(): void
    {
        $sender = new RecordingClientMessageSender;
        $this->app->instance(ClientMessageSender::class, $sender);
        [$practice, $record] = $this->clientWithRecord('1990-05-17');
        $noConsent = $this->recordFor($practice, 'Bez pristanka', '1990-05-17');
        $other = $this->recordFor($practice, 'Drugi dan', '1990-06-01');
        $this->grantBirthdayConsent($record);
        $this->grantBirthdayConsent($other);
        $organization = Organization::query()->findOrFail($practice['organization']->id);
        $service = app(BirthdayGreetingService::class);
        $today = CarbonImmutable::parse('2026-05-17 09:00:00');

        $this->assertSame(0, $service->run($organization, $today), 'ukljucivanje je opt-in biznisa');

        app(CrmSettingsRepository::class)->forOrganization($organization->id)->forceFill(['birthday_greeting_enabled' => true, 'birthday_bonus_points' => 20])->save();

        $this->assertSame(1, $service->run($organization, $today));
        $this->assertCount(1, $sender->sent);
        $this->assertSame($record->patient_identity_id, $sender->sent[0]['patient']);
        $this->assertSame(20, $record->refresh()->loyalty_points);
        $this->assertSame(2026, $record->birthday_greeted_year);
        $this->assertSame(0, $noConsent->refresh()->loyalty_points);

        $this->assertSame(0, $service->run($organization, $today), 'jednom godisnje');
        $this->assertSame(1, $service->run($organization, $today->addYear()->setMonth(5)->setDay(17)));
    }

    public function test_birthday_greeting_needs_a_valid_consent_row_not_just_the_legacy_flag_and_stops_after_revoke(): void
    {
        $sender = new RecordingClientMessageSender;
        $this->app->instance(ClientMessageSender::class, $sender);
        [$practice, $record] = $this->clientWithRecord('1990-05-17');
        $record->forceFill(['marketing_opt_in' => true])->save();
        app(CrmSettingsRepository::class)->forOrganization($practice['organization']->id)->forceFill(['birthday_greeting_enabled' => true])->save();
        $organization = Organization::query()->findOrFail($practice['organization']->id);
        $today = CarbonImmutable::parse('2026-05-17 09:00:00');

        $this->assertSame(0, app(BirthdayGreetingService::class)->run($organization, $today), 'sama zastavica bez pristanka ne salje');

        $this->grantBirthdayConsent($record);
        app(MarketingConsentService::class)->revokeAll($record->patient_identity_id);

        $this->assertSame(0, app(BirthdayGreetingService::class)->run($organization, $today), 'opozvan pristanak ne salje');
        $this->assertFalse((bool) $record->refresh()->marketing_opt_in);
        $this->assertSame([], $sender->sent);
    }

    private function grantBirthdayConsent(OrganizationPatientRecord $record): void
    {
        app(MarketingConsentService::class)->grantAll($record->patient_identity_id, MarketingConsent::SOURCE_PRACTICE);
    }

    public function test_failed_delivery_does_not_mark_greeted(): void
    {
        $sender = new RecordingClientMessageSender;
        $sender->succeed = false;
        $this->app->instance(ClientMessageSender::class, $sender);
        [$practice, $record] = $this->clientWithRecord('1990-05-17');
        $this->grantBirthdayConsent($record);
        app(CrmSettingsRepository::class)->forOrganization($practice['organization']->id)->forceFill(['birthday_greeting_enabled' => true])->save();

        $count = app(BirthdayGreetingService::class)->run(Organization::query()->findOrFail($practice['organization']->id), CarbonImmutable::parse('2026-05-17'));

        $this->assertSame(0, $count);
        $this->assertNull($record->refresh()->birthday_greeted_year);
    }

    public function test_leap_day_birthday_is_greeted_on_feb_28_in_common_years(): void
    {
        $patient = new PatientIdentity(['date_of_birth_enc' => EncryptedBinary::encrypt('1992-02-29')]);

        $this->assertTrue(BirthdayGreetingService::isBirthday($patient, CarbonImmutable::parse('2027-02-28')));
        $this->assertFalse(BirthdayGreetingService::isBirthday($patient, CarbonImmutable::parse('2027-03-01')));
        $this->assertTrue(BirthdayGreetingService::isBirthday($patient, CarbonImmutable::parse('2028-02-29')));
    }

    public function test_other_tenants_crm_data_is_invisible(): void
    {
        [$a, $recordA] = $this->clientWithRecord();
        app(ClientTagService::class)->create('Samo A');
        app(ClientNoteService::class)->add($recordA, 'tajna', null);
        app(LoyaltyService::class)->award($recordA, 5, 'manual');

        $b = $this->makeBookablePractice();
        $this->actAs($b);

        $this->assertSame(0, ClientTag::query()->count());
        $this->assertSame(0, ClientNote::query()->count());
        $this->assertSame(0, LoyaltyLedgerEntry::query()->count());
        $this->assertSame(0, OrganizationPatientRecord::query()->count());
        $this->assertSame($a['organization']->id, $recordA->organization_id);
    }

    /**
     * @return array{0: Practice, 1: OrganizationPatientRecord}
     */
    private function clientWithRecord(?string $dob = null): array
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);

        return [$practice, $this->recordFor($practice, 'Klijent', $dob)];
    }

    /**
     * @param  Practice  $practice
     */
    private function recordFor(array $practice, string $name, ?string $dob = null): OrganizationPatientRecord
    {
        $patient = $this->makePatient($practice['organization'], $name);

        if ($dob !== null) {
            $patient->forceFill(['date_of_birth_enc' => EncryptedBinary::encrypt($dob)])->save();
        }

        return OrganizationPatientRecord::create(['organization_id' => $practice['organization']->id, 'patient_identity_id' => $patient->id, 'status' => 'active']);
    }

    /**
     * @param  array<string, mixed>  $rules
     * @return list<string>
     */
    private function segmentIds(ClientSegmentResolver $resolver, array $rules): array
    {
        $ids = $resolver->resolve($rules)->map(fn (OrganizationPatientRecord $r): string => $r->id)->all();
        sort($ids);

        return $ids;
    }

    private function patientOf(OrganizationPatientRecord $record): PatientIdentity
    {
        return PatientIdentity::query()->findOrFail($record->patient_identity_id);
    }

    /**
     * @param  Practice  $practice
     */
    private function publicize(array $practice): void
    {
        $practice['location']->forceFill(['public_listed' => true, 'public_slug' => 'crm-'.substr(md5((string) $practice['location']->id), 0, 8), 'booking_min_notice_minutes' => 0, 'booking_max_advance_days' => 90])->save();
        $practice['service']->forceFill(['public' => true, 'booking_mode' => BookingMode::Direct->value])->save();
        RateLimiter::clear('public-booking|127.0.0.1');
    }
}
