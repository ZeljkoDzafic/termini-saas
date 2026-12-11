<?php

declare(strict_types=1);

namespace Tests\Feature\Availability;

use App\Domain\Availability\ClosureImpactAnalyzer;
use App\Domain\Marketplace\TrustSignalsService;
use App\Models\Appointment;
use App\Models\LocationClosure;
use App\Models\PatientIdentity;
use App\Models\Review;
use App\Support\Database\Values\TimeRange;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Availability\Support\BookingFixtures;
use Tests\Support\RestrictedDatabaseRole;
use Tests\TestCase;

/**
 * X42: `TrustSignalsService` i `ClosureImpactAnalyzer` ranije su citali `appointments` bez tenant konteksta pa bi pod
 * PRODUKCIJSKOM DB ulogom (NOBYPASSRLS) vracali 0 / praznu listu. Sada rade u kontekstu biznisa; test dokazuje i da
 * tudji biznis ne ulazi u rezultat.
 */
final class TrustAndClosureRestrictedRoleTest extends TestCase
{
    use BookingFixtures;
    use DatabaseTransactions;
    use RestrictedDatabaseRole;

    public function test_trust_signals_count_completed_appointments_under_restricted_role(): void
    {
        $this->prepareRestrictedRole();

        $organization = $this->makeOrganization();
        $other = $this->makeOrganization();
        $location = $this->makeLocation($organization);
        $otherLocation = $this->makeLocation($other);
        $provider = $this->makeProvider();
        $this->makeEngagement($provider, $organization, $location);
        $patient = PatientIdentity::create([]);

        $make = function (string $orgId, string $locId, string $status, int $daysAgo) use ($provider, $patient): Appointment {
            $start = CarbonImmutable::now()->subDays($daysAgo);

            return Appointment::create([
                'organization_id' => $orgId, 'location_id' => $locId, 'provider_id' => $provider->id, 'patient_identity_id' => $patient->id,
                'slot' => new TimeRange($start, $start->addHour()), 'status' => $status,
            ]);
        };
        $done1 = $make($organization->id, $location->id, 'completed', 1);
        $make($organization->id, $location->id, 'completed', 2);
        $make($organization->id, $location->id, 'confirmed', -3);
        // Isti `provider_id` kod drugog biznisa bez angazmana: ne smije ulaziti u broj.
        $make($other->id, $otherLocation->id, 'completed', 1);
        Review::create([
            'organization_id' => $organization->id, 'patient_identity_id' => $patient->id, 'appointment_id' => $done1->id,
            'rating' => 4, 'comment' => 'Ok', 'verified_visit' => true, 'status' => 'published', 'published_at' => now(),
        ]);

        $this->asRestricted();
        // Bez konteksta rola vidi samo termin sa objavljenom recenzijom (`public_reviewed_read`), ne i ostale zavrsene.
        $this->assertSame(1, DB::table('appointments')->where('provider_id', $provider->id)->where('status', 'completed')->count());

        $signals = app(TrustSignalsService::class)->forProvider($provider);

        $this->assertSame(2, $signals['completed_appointments_count']);
        $this->assertSame(1, $signals['reviews_count']);
        $this->assertEquals(4.0, $signals['rating_average']);
    }

    public function test_closure_impact_lists_confirmed_appointments_under_restricted_role(): void
    {
        $this->prepareRestrictedRole();

        $organization = $this->makeOrganization();
        $location = $this->makeLocation($organization);
        $provider = $this->makeProvider();
        $patient = PatientIdentity::create([]);
        $start = CarbonImmutable::parse('2027-03-01 10:00:00', 'UTC');
        $hit = Appointment::create([
            'organization_id' => $organization->id, 'location_id' => $location->id, 'provider_id' => $provider->id, 'patient_identity_id' => $patient->id,
            'slot' => new TimeRange($start, $start->addHour()), 'status' => 'confirmed',
        ]);
        Appointment::create([
            'organization_id' => $organization->id, 'location_id' => $location->id, 'provider_id' => $provider->id, 'patient_identity_id' => $patient->id,
            'slot' => new TimeRange($start->addDays(5), $start->addDays(5)->addHour()), 'status' => 'confirmed',
        ]);
        $closure = LocationClosure::create([
            'organization_id' => $organization->id, 'location_id' => $location->id, 'closure_type' => 'other',
            'period' => new TimeRange($start->subHour(), $start->addDay()), 'published' => false,
        ]);

        $this->asRestricted();

        $impacted = (new ClosureImpactAnalyzer)->impactedAppointments($closure);

        $this->assertSame([$hit->id], $impacted->pluck('id')->all());
    }
}
