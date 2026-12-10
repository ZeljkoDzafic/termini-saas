<?php

declare(strict_types=1);

namespace Tests\Feature\Directory;

use App\Domain\Directory\Search\Coordinates;
use App\Domain\Directory\Search\DirectoryCache;
use App\Domain\Directory\Search\LocationOpeningHoursOpenNowResolver;
use App\Domain\Directory\Search\PracticeSearchQuery;
use App\Domain\Directory\Search\PracticeSearchService;
use App\Domain\Directory\Search\PublicProfileService;
use App\Models\Appointment;
use App\Models\Location;
use App\Models\LocationOpeningHour;
use App\Models\Organization;
use App\Models\PatientIdentity;
use App\Models\Review;
use App\Support\Database\Values\TimeRange;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Support\RestrictedDatabaseRole;
use Tests\TestCase;

/**
 * Javni imenik i profil citaju objavljene recenzije bez tenant konteksta; pod PRODUKCIJSKOM DB ulogom to mora raditi
 * (recenzije su javne po dizajnu, ali upit ih veze sa `appointments`, koji su pod RLS-om biznisa).
 */
final class PublicReviewsRestrictedRoleTest extends TestCase
{
    use DatabaseTransactions;
    use RestrictedDatabaseRole;

    public function test_directory_rating_and_profile_reviews_are_visible_without_tenant_context(): void
    {
        Cache::flush();
        $this->prepareRestrictedRole();

        $organization = Organization::create(['legal_name' => 'Rev d.o.o.', 'public_name' => 'Rev', 'country_code' => 'BA']);
        $location = Location::create([
            'organization_id' => $organization->id, 'name' => 'Rev Salon', 'city' => 'Banja Luka', 'street' => 'Test 1', 'timezone' => 'Europe/Sarajevo',
            'latitude' => 44.7722, 'longitude' => 17.1910, 'geocode_status' => 'geocoded', 'geocoded_at' => now(), 'public_listed' => true,
            'public_slug' => 'rev-'.strtolower(bin2hex(random_bytes(4))),
        ]);
        LocationOpeningHour::create(['organization_id' => $organization->id, 'location_id' => $location->id, 'weekday' => 1, 'opens_at' => '00:00:00', 'closes_at' => '23:59:00']);
        $patient = PatientIdentity::create([]);
        $appointment = Appointment::create([
            'organization_id' => $organization->id, 'location_id' => $location->id, 'patient_identity_id' => $patient->id,
            'slot' => new TimeRange(CarbonImmutable::now()->subDay(), CarbonImmutable::now()->subDay()->addHour()), 'status' => 'completed',
        ]);
        Review::create([
            'organization_id' => $organization->id, 'patient_identity_id' => $patient->id, 'appointment_id' => $appointment->id,
            'rating' => 5, 'comment' => 'Odlicno', 'verified_visit' => true, 'status' => 'published', 'published_at' => now(),
        ]);

        $pending = Appointment::create([
            'organization_id' => $organization->id, 'location_id' => $location->id, 'patient_identity_id' => $patient->id,
            'slot' => new TimeRange(CarbonImmutable::now()->subDays(2), CarbonImmutable::now()->subDays(2)->addHour()), 'status' => 'completed',
        ]);
        Review::create([
            'organization_id' => $organization->id, 'patient_identity_id' => $patient->id, 'appointment_id' => $pending->id,
            'rating' => 1, 'comment' => 'Na cekanju', 'verified_visit' => true, 'status' => 'pending',
        ]);
        Appointment::create([
            'organization_id' => $organization->id, 'location_id' => $location->id, 'patient_identity_id' => $patient->id,
            'slot' => new TimeRange(CarbonImmutable::now()->addDay(), CarbonImmutable::now()->addDay()->addHour()), 'status' => 'confirmed',
        ]);

        $this->asRestricted();

        // Politika izlaze SAMO termin sa objavljenom recenzijom; nista drugo bez konteksta biznisa.
        $visible = DB::table('appointments')->pluck('id')->all();
        $this->assertSame([$appointment->id], $visible);

        $page = (new PracticeSearchService(new LocationOpeningHoursOpenNowResolver, new DirectoryCache))
            ->search(new PracticeSearchQuery(coordinates: new Coordinates(44.7722, 17.1910), radiusKm: 20));
        $this->assertCount(1, $page->items);
        $this->assertSame(1, $page->items[0]->reviewsCount, 'Broj recenzija u imeniku pod produkcijskom ulogom.');
        $this->assertEquals(5.0, $page->items[0]->ratingAverage);

        $profile = app(PublicProfileService::class)->findBySlug((string) $location->public_slug);
        $reviews = $profile['reviews'];
        $this->assertIsArray($reviews);
        $this->assertSame(1, $reviews['count'] ?? null);
    }
}
