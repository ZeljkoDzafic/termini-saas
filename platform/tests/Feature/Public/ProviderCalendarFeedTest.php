<?php

declare(strict_types=1);

namespace Tests\Feature\Public;

use App\Domain\Clinical\Shared\EncryptedBinary;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\PatientIdentity;
use App\Support\Database\Values\TimeRange;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\URL;
use Tests\Feature\Availability\Support\BookingFixtures;
use Tests\Support\RestrictedDatabaseRole;
use Tests\TestCase;

/**
 * ICS feed po provideru (ProviderCalendarFeedController, MOBILE-STRATEGY.md Faza 1).
 *
 * Acceptance kriteriji:
 *  - potpisan URL vraca text/calendar sa VEVENT-om za POTVRDJEN termin providera;
 *  - URL bez potpisa / sa pokvarenim potpisom se odbija (403) — feed nije javan endpoint;
 *  - MINIMIZACIJA: feed NIKAD ne sadrzi ime pacijenta ni bilo koji njegov identifikator
 *    (zivi na serverima kalendarskih provajdera — tretira se kao javan);
 *  - tudji, otkazani i termini van prozora ne ulaze u feed.
 */
final class ProviderCalendarFeedTest extends TestCase
{
    use BookingFixtures;
    use DatabaseTransactions;
    use RestrictedDatabaseRole;

    private const string PATIENT_NAME = 'Amina Testic';

    public function test_signed_feed_contains_confirmed_appointment_but_no_patient_identifiers(): void
    {
        $organization = $this->makeOrganization();
        $location = $this->makeLocation($organization, ['name' => 'Centar Sarajevo']);
        $provider = $this->makeProvider();
        $this->makeEngagement($provider, $organization, $location);
        $service = $this->makeService($organization, ['name' => 'Kontrolni pregled']);

        $patient = PatientIdentity::create([
            'legal_name_enc' => EncryptedBinary::encrypt(self::PATIENT_NAME),
            'contact_enc' => EncryptedBinary::encrypt('+38761111222'),
        ]);

        $start = CarbonImmutable::now()->addDays(3)->setTime(10, 0);

        $appointment = Appointment::create([
            'organization_id' => $organization->id,
            'location_id' => $location->id,
            'patient_identity_id' => $patient->id,
            'provider_id' => $provider->id,
            'service_id' => $service->id,
            'slot' => new TimeRange($start, $start->addMinutes(30)),
            'status' => AppointmentStatus::Confirmed,
        ]);

        $body = (string) $this->get(URL::signedRoute('calendar.provider', ['provider' => $provider->id]))
            ->assertOk()
            ->assertHeader('Content-Type', 'text/calendar; charset=UTF-8')
            ->getContent();

        $this->assertStringContainsString('BEGIN:VCALENDAR', $body);
        $this->assertStringContainsString('UID:appointment-'.$appointment->id.'@nadjitermin.com', $body);
        $this->assertStringContainsString('DTSTART:'.$start->utc()->format('Ymd\THis\Z'), $body);
        $this->assertStringContainsString('SUMMARY:Termin — Kontrolni pregled', $body);
        $this->assertStringContainsString('LOCATION:Centar Sarajevo', $body);

        // Minimizacija — nijedan podatak pacijenta, ni u jednom obliku.
        $this->assertStringNotContainsString(self::PATIENT_NAME, $body);
        $this->assertStringNotContainsString('Amina', $body);
        $this->assertStringNotContainsString('38761111222', $body);
        $this->assertStringNotContainsString($patient->id, $body);
    }

    public function test_unsigned_or_tampered_url_is_rejected(): void
    {
        $provider = $this->makeProvider();

        $this->get(route('calendar.provider', ['provider' => $provider->id]))->assertForbidden();

        $signed = URL::signedRoute('calendar.provider', ['provider' => $provider->id]);
        $this->get($signed.'tampered')->assertForbidden();
    }

    public function test_feed_excludes_foreign_cancelled_and_out_of_window_appointments(): void
    {
        $organization = $this->makeOrganization();
        $location = $this->makeLocation($organization);
        $provider = $this->makeProvider();
        $this->makeEngagement($provider, $organization, $location);
        $otherProvider = $this->makeProvider();

        $base = CarbonImmutable::now()->addDays(5)->setTime(9, 0);

        $make = function (array $attributes) use ($organization, $location, $base): Appointment {
            /** @var array<string, mixed> $payload */
            $payload = [
                'organization_id' => $organization->id,
                'location_id' => $location->id,
                'slot' => new TimeRange($base, $base->addMinutes(30)),
                'status' => AppointmentStatus::Confirmed,
                ...$attributes,
            ];

            return Appointment::create($payload);
        };

        $mine = $make(['provider_id' => $provider->id]);
        $foreign = $make(['provider_id' => $otherProvider->id]);
        $cancelled = $make(['provider_id' => $provider->id, 'status' => AppointmentStatus::Cancelled]);
        $farFuture = $make([
            'provider_id' => $provider->id,
            'slot' => new TimeRange($base->addDays(200), $base->addDays(200)->addMinutes(30)),
        ]);

        $body = (string) $this->get(URL::signedRoute('calendar.provider', ['provider' => $provider->id]))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('appointment-'.$mine->id, $body);
        $this->assertStringNotContainsString('appointment-'.$foreign->id, $body);
        $this->assertStringNotContainsString('appointment-'.$cancelled->id, $body);
        $this->assertStringNotContainsString('appointment-'.$farFuture->id, $body);
    }

    public function test_feed_lists_appointments_of_every_business_under_the_restricted_role(): void
    {
        $this->prepareRestrictedRole();
        $provider = $this->makeProvider();
        $start = CarbonImmutable::now()->addDays(4)->setTime(10, 0);
        $ids = [];

        foreach (['Prvi biznis', 'Drugi biznis'] as $i => $name) {
            $organization = $this->makeOrganization();
            $location = $this->makeLocation($organization, ['name' => $name]);
            $this->makeEngagement($provider, $organization, $location);
            $service = $this->makeService($organization, ['name' => 'Usluga '.$i]);
            $patient = PatientIdentity::create([]);
            $ids[] = Appointment::create([
                'organization_id' => $organization->id,
                'location_id' => $location->id,
                'patient_identity_id' => $patient->id,
                'provider_id' => $provider->id,
                'service_id' => $service->id,
                'slot' => new TimeRange($start->addHours($i), $start->addHours($i)->addMinutes(30)),
                'status' => AppointmentStatus::Confirmed,
            ])->id;
        }

        app(TenantContext::class)->forget();
        $url = URL::signedRoute('calendar.provider', ['provider' => $provider->id]);

        $this->asRestricted();
        $body = (string) $this->get($url)->assertOk()->getContent();

        foreach ($ids as $id) {
            $this->assertStringContainsString('appointment-'.$id, $body);
        }
        $this->assertStringContainsString('LOCATION:Prvi biznis', $body);
        $this->assertStringContainsString('LOCATION:Drugi biznis', $body);
    }
}
