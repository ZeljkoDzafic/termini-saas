<?php

declare(strict_types=1);

namespace Tests\Feature\Scheduling;

use App\Domain\Scheduling\BookingService;
use App\Domain\Scheduling\IndirectBookingService;
use App\Domain\Scheduling\InvalidLicenseForBookingException;
use App\Enums\AppointmentStatus;
use App\Events\LicenseExpiringSoon;
use App\Models\Appointment;
use App\Models\AppointmentResource;
use App\Models\Location;
use App\Models\NotificationLog;
use App\Models\Organization;
use App\Models\Provider;
use App\Models\ProviderBusyInterval;
use App\Models\ProviderEngagement;
use App\Models\ProviderLicense;
use App\Models\Service;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Tests\Feature\Availability\Support\BookingFixtures;
use Tests\TestCase;

/**
 * T110 / spec.md US-02A / FR-014: istekla ili suspendovana licenca zaustavlja NOVI JAVNI booking
 * za tog pruzaoca, a obavjestenje o skorom isteku se generise prije `expires_on`
 * (`licenses:notify-expiring`) — samo metapodaci u notification_log (AGENTS.md pravilo 7).
 */
final class LicenseBookingGuardTest extends TestCase
{
    use BookingFixtures;
    use DatabaseTransactions;

    public function test_expired_license_blocks_new_public_direct_booking(): void
    {
        [$organization, $location, $provider, $engagement, $service] = $this->makeBookableScenario();
        $this->makeLicense($provider, 'expired');

        $start = CarbonImmutable::parse('2026-06-01 10:00:00', 'Europe/Sarajevo');

        try {
            app(BookingService::class)->confirm(
                $service, $location, $engagement, $start, $start->addMinutes(30),
                patientIdentityId: null,
                source: 'patient_portal',
            );
            $this->fail('Ocekivan InvalidLicenseForBookingException za expired licencu na javnom putu.');
        } catch (InvalidLicenseForBookingException) {
            // ocekivano
        }

        // Guard je odbio PRIJE transakcije — nista ne smije biti upisano.
        $this->assertSame(0, Appointment::query()->count());
        $this->assertSame(0, ProviderBusyInterval::query()->where('provider_id', $provider->id)->count());
    }

    public function test_suspended_license_blocks_confirmation_of_public_indirect_request(): void
    {
        [$organization, $location, $provider, $engagement, $service] = $this->makeBookableScenario(['booking_mode' => 'indirect']);
        $this->makeLicense($provider, 'suspended');

        $start = CarbonImmutable::parse('2026-06-01 10:00:00', 'Europe/Sarajevo');
        $indirect = app(IndirectBookingService::class);

        // Zahtjev bez konkretnog pruzaoca prolazi (pruzalac se bira tek pri potvrdi)...
        $appointment = $indirect->request($service, $location, $start, $start->addMinutes(30), patientIdentityId: null);

        // ...ali potvrda NOVOG javnog termina za suspendovanog pruzaoca mora pasti.
        try {
            $indirect->confirm($appointment, $service, $location, $engagement, $start, $start->addMinutes(30));
            $this->fail('Ocekivan InvalidLicenseForBookingException za suspended licencu pri potvrdi javnog zahtjeva.');
        } catch (InvalidLicenseForBookingException) {
            // ocekivano
        }

        $freshAppointment = $appointment->fresh();
        $this->assertNotNull($freshAppointment);
        $this->assertSame(AppointmentStatus::Requested, $freshAppointment->status);
        $this->assertSame(0, ProviderBusyInterval::query()->where('appointment_id', $appointment->id)->count());
        $this->assertSame(0, AppointmentResource::query()->where('appointment_id', $appointment->id)->count());
    }

    public function test_verified_active_license_does_not_block_public_booking(): void
    {
        [$organization, $location, $provider, $engagement, $service] = $this->makeBookableScenario();
        $this->makeLicense($provider, 'verified', CarbonImmutable::now()->addYear());

        $start = CarbonImmutable::parse('2026-06-01 10:00:00', 'Europe/Sarajevo');

        $appointment = app(BookingService::class)->confirm(
            $service, $location, $engagement, $start, $start->addMinutes(30),
            patientIdentityId: null,
            source: 'patient_portal',
        );

        $this->assertSame(AppointmentStatus::Confirmed, $appointment->status);
    }

    public function test_provider_without_any_license_is_not_blocked_on_public_path(): void
    {
        // Task kartica T110: blokada je definisana nad statusima expired/suspended — odsustvo
        // licence NE blokira (workflow verifikacije licenci je T107, odvojen posao).
        [$organization, $location, $provider, $engagement, $service] = $this->makeBookableScenario();

        $start = CarbonImmutable::parse('2026-06-01 10:00:00', 'Europe/Sarajevo');

        $appointment = app(BookingService::class)->confirm(
            $service, $location, $engagement, $start, $start->addMinutes(30),
            patientIdentityId: null,
            source: 'patient_portal',
        );

        $this->assertSame(AppointmentStatus::Confirmed, $appointment->status);
    }

    public function test_staff_booking_is_not_blocked_by_expired_license(): void
    {
        // Interno zakazivanje osoblja NIJE javni booking — ordinacija mora moci upravljati
        // kalendarom (npr. preraspodjela postojecih pacijenata) dok traje odluka o licenci.
        [$organization, $location, $provider, $engagement, $service] = $this->makeBookableScenario();
        $this->makeLicense($provider, 'expired');

        $start = CarbonImmutable::parse('2026-06-01 10:00:00', 'Europe/Sarajevo');

        $appointment = app(BookingService::class)->confirm(
            $service, $location, $engagement, $start, $start->addMinutes(30),
            patientIdentityId: null,
            source: 'staff',
        );

        $this->assertSame(AppointmentStatus::Confirmed, $appointment->status);
    }

    public function test_command_writes_notification_log_for_expiring_license_and_does_not_duplicate_it(): void
    {
        Event::fake([LicenseExpiringSoon::class]);

        $organization = $this->makeOrganization();
        $location = $this->makeLocation($organization);
        app(TenantContext::class)->set($organization->id);

        $provider = $this->makeProvider();
        $this->makeEngagement($provider, $organization, $location);
        // Istice unutar default prozora od 30 dana (config/licenses.php).
        $expiring = $this->makeLicense($provider, 'verified', CarbonImmutable::now()->addDays(10));

        // Kontrolna grupa: istice DALEKO van prozora — ne smije dobiti obavjestenje.
        $farProvider = $this->makeProvider();
        $this->makeEngagement($farProvider, $organization, $location);
        $this->makeLicense($farProvider, 'verified', CarbonImmutable::now()->addDays(200));

        $this->artisanCommand('licenses:notify-expiring')->assertExitCode(0);

        $logs = NotificationLog::query()->where('template_key', 'license_expiry_warning')->get();
        $this->assertCount(1, $logs);
        $this->assertStringContainsString($expiring->id, (string) $logs[0]?->provider_message_id);
        Event::assertDispatchedTimes(LicenseExpiringSoon::class, 1);

        // Drugi (dnevni) poziv NE duplira zapis za istu licencu/expires_on.
        $this->artisanCommand('licenses:notify-expiring')->assertExitCode(0);

        $this->assertSame(1, NotificationLog::query()->where('template_key', 'license_expiry_warning')->count());
        Event::assertDispatchedTimes(LicenseExpiringSoon::class, 1);
    }

    public function test_notification_log_record_contains_only_metadata_and_no_free_text(): void
    {
        $organization = $this->makeOrganization();
        $location = $this->makeLocation($organization);
        app(TenantContext::class)->set($organization->id);

        $provider = $this->makeProvider();
        $this->makeEngagement($provider, $organization, $location);
        $license = $this->makeLicense($provider, 'verified', CarbonImmutable::now()->addDays(7));

        $this->artisanCommand('licenses:notify-expiring')->assertExitCode(0);

        $log = NotificationLog::query()->where('template_key', 'license_expiry_warning')->first();
        $this->assertNotNull($log);

        // AGENTS.md pravilo 7 / T1204: samo metapodaci — kanal, template_key, status i interna
        // referenca (UUID + ISO datum), nikad slobodan tekst poruke ni licencni podaci.
        $this->assertSame('license_expiry_warning', $log->template_key);
        $this->assertSame('queued', $log->status);
        $this->assertNull($log->patient_identity_id);
        $this->assertNull($log->error);
        $this->assertNull($log->sent_at);
        $this->assertSame(
            sprintf('license:%s:%s', $license->id, $license->expires_on?->toDateString()),
            $log->provider_message_id,
        );
        $this->assertMatchesRegularExpression(
            '/^license:[0-9a-f-]{36}:\d{4}-\d{2}-\d{2}$/',
            (string) $log->provider_message_id,
        );
    }

    /**
     * Kompletan "bukabilan" scenario (ponedjeljak 2026-06-01, isti datum kao ostali Scheduling
     * testovi) + tenant kontekst.
     *
     * @param  array<string, mixed>  $serviceAttributes
     * @return array{0: Organization, 1: Location, 2: Provider, 3: ProviderEngagement, 4: Service}
     */
    private function makeBookableScenario(array $serviceAttributes = []): array
    {
        $organization = $this->makeOrganization();
        $location = $this->makeLocation($organization);
        app(TenantContext::class)->set($organization->id);

        $this->makeOpeningHours($location, weekday: 1, opensAt: '08:00:00', closesAt: '18:00:00');

        $provider = $this->makeProvider();
        $engagement = $this->makeEngagement($provider, $organization, $location);
        $this->makeEngagementSchedule($engagement, $location, weekday: 1, startsAt: '08:00:00', endsAt: '18:00:00');
        $this->makeChair($organization, $location);
        $service = $this->makeService($organization, $serviceAttributes);

        return [$organization, $location, $provider, $engagement, $service];
    }

    private function makeLicense(Provider $provider, string $status, ?CarbonImmutable $expiresOn = null): ProviderLicense
    {
        return ProviderLicense::create([
            'provider_id' => $provider->id,
            'license_type' => 'dental',
            'license_number_enc' => 'enc',
            'license_number_hash' => 'hash-'.Str::random(12),
            'country_code' => 'BA',
            'regulator_name' => 'Komora',
            'status' => $status,
            'expires_on' => $expiresOn,
        ]);
    }
}
