<?php

declare(strict_types=1);

namespace Tests\Feature\Models;

use App\Models\ConsentGrant;
use App\Models\Location;
use App\Models\LocationClosure;
use App\Models\LocationOpeningHour;
use App\Models\Organization;
use App\Models\PatientIdentity;
use App\Models\ToothEvent;
use App\Support\Database\Values\DateRange;
use App\Support\Database\Values\TimeRange;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Range parsiranje je klasican izvor tihih gresaka — ovi testovi upisuju red kroz Eloquent,
 * citaju ga NAZAD (novom upitnom instancom, ne iz memorije) i porede vrijednosti, kroz pravu
 * PostgreSQL bazu (vidi phpunit.xml).
 */
final class CastRoundTripTest extends TestCase
{
    use DatabaseTransactions;

    public function test_tstzrange_round_trips_through_location_closures(): void
    {
        $organization = Organization::create([
            'legal_name' => 'Ordinacija d.o.o.',
            'public_name' => 'Ordinacija',
            'country_code' => 'BA',
        ]);
        $location = Location::create([
            'organization_id' => $organization->id,
            'name' => 'Glavna lokacija',
        ]);

        $start = CarbonImmutable::parse('2026-08-01 08:00:00', 'UTC');
        $end = CarbonImmutable::parse('2026-08-01 12:30:00', 'UTC');

        $closure = LocationClosure::create([
            'organization_id' => $organization->id,
            'location_id' => $location->id,
            'closure_type' => 'renovation',
            'period' => new TimeRange($start, $end),
        ]);

        app(TenantContext::class)->set($organization->id);
        $fresh = LocationClosure::query()->findOrFail($closure->id);

        // @phpstan-ignore method.alreadyNarrowedType (dokazuje STVARNI runtime cast nakon round-trip-a kroz DB, ne samo docblock tip)
        $this->assertInstanceOf(TimeRange::class, $fresh->period);
        $this->assertNotNull($fresh->period->start);
        $this->assertNotNull($fresh->period->end);
        $this->assertTrue($start->equalTo($fresh->period->start));
        $this->assertTrue($end->equalTo($fresh->period->end));
        $this->assertTrue($fresh->period->startInclusive);
        $this->assertFalse($fresh->period->endInclusive);
    }

    public function test_daterange_round_trips_through_location_opening_hours(): void
    {
        $organization = Organization::create([
            'legal_name' => 'Ordinacija d.o.o.',
            'public_name' => 'Ordinacija',
            'country_code' => 'BA',
        ]);
        $location = Location::create([
            'organization_id' => $organization->id,
            'name' => 'Glavna lokacija',
        ]);

        $start = CarbonImmutable::parse('2026-08-01');

        $openingHour = LocationOpeningHour::create([
            'organization_id' => $organization->id,
            'location_id' => $location->id,
            'weekday' => 1,
            'opens_at' => '08:00:00',
            'closes_at' => '16:00:00',
            'effective_range' => new DateRange($start, null),
        ]);

        app(TenantContext::class)->set($organization->id);
        $fresh = LocationOpeningHour::query()->findOrFail($openingHour->id);

        // @phpstan-ignore method.alreadyNarrowedType (dokazuje STVARNI runtime cast nakon round-trip-a kroz DB, ne samo docblock tip)
        $this->assertInstanceOf(DateRange::class, $fresh->effective_range);
        $this->assertNotNull($fresh->effective_range->start);
        $this->assertTrue($start->isSameDay($fresh->effective_range->start));
        $this->assertNull($fresh->effective_range->end);
        // PostgreSQL kanonizuje daterange na poluotvoren oblik bez obzira kako je unesen.
        $this->assertTrue($fresh->effective_range->startInclusive);
        $this->assertFalse($fresh->effective_range->endInclusive);
    }

    public function test_array_of_strings_round_trips_through_consent_grants_scopes(): void
    {
        $recipientOrganization = Organization::create([
            'legal_name' => 'Primalac d.o.o.',
            'public_name' => 'Primalac',
            'country_code' => 'BA',
        ]);
        $patientIdentity = PatientIdentity::create([]);

        $scopes = ['clinical_notes:read', 'documents:read', 'tooth_events:read'];

        $consentGrant = ConsentGrant::create([
            'patient_identity_id' => $patientIdentity->id,
            'recipient_organization_id' => $recipientOrganization->id,
            'source_organization_ids' => [],
            'scopes' => $scopes,
            'purpose' => 'second_opinion',
            'notice_version' => 'v1',
        ]);

        $fresh = ConsentGrant::query()->findOrFail($consentGrant->id);

        $this->assertSame($scopes, $fresh->scopes);
        $this->assertSame([], $fresh->source_organization_ids);
    }

    public function test_array_of_strings_round_trips_through_tooth_events_surfaces(): void
    {
        $organization = Organization::create([
            'legal_name' => 'Ordinacija d.o.o.',
            'public_name' => 'Ordinacija',
            'country_code' => 'BA',
        ]);
        $patientIdentity = PatientIdentity::create([]);

        $surfaces = ['mesial', 'distal', 'occlusal'];

        $toothEvent = ToothEvent::create([
            'organization_id' => $organization->id,
            'patient_identity_id' => $patientIdentity->id,
            'dentition' => 'permanent',
            'tooth_code' => '11',
            'surfaces' => $surfaces,
            'event_type' => 'caries',
        ]);

        app(TenantContext::class)->set($organization->id);
        $fresh = ToothEvent::query()->findOrFail($toothEvent->id);

        $this->assertSame($surfaces, $fresh->surfaces);
    }
}
