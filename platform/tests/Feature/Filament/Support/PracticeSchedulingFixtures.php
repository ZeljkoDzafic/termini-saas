<?php

declare(strict_types=1);

namespace Tests\Feature\Filament\Support;

use App\Domain\Clinical\Shared\EncryptedBinary;
use App\Domain\Identity\CurrentUserContext;
use App\Domain\Scheduling\BookingService;
use App\Models\Appointment;
use App\Models\Location;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\PatientIdentity;
use App\Models\PracticeRelationship;
use App\Models\Provider;
use App\Models\ProviderEngagement;
use App\Models\Service;
use App\Models\User;
use App\Support\Authorization\Role;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Tests\Feature\Availability\Support\BookingFixtures;

/**
 * Bukabilna ordinacija (lokacija radi svaki dan 08-16, jedan stomatolog, jedna stolica, usluga
 * od 30 min) + korisnik sa ulogom, za Filament testove kalendara i termina (spec 002).
 *
 * @phpstan-type Practice array{organization: Organization, user: User, location: Location, provider: Provider, engagement: ProviderEngagement, service: Service}
 */
trait PracticeSchedulingFixtures
{
    use BookingFixtures;

    /**
     * @return Practice
     */
    protected function makeBookablePractice(Role $role = Role::OwnerAdmin): array
    {
        $organization = $this->makeOrganization();
        $user = $this->makeMember($organization, $role);

        app(TenantContext::class)->set($organization->id);

        $location = $this->makeLocation($organization, ['name' => 'Centar']);
        $provider = $this->makeProvider(['display_name' => 'Dr. Lejla Test']);
        $engagement = $this->makeEngagement($provider, $organization, $location);

        for ($weekday = 0; $weekday <= 6; $weekday++) {
            $this->makeOpeningHours($location, $weekday, '08:00:00', '16:00:00');
            $this->makeEngagementSchedule($engagement, $location, $weekday, '08:00:00', '16:00:00');
        }

        $this->makeChair($organization, $location);
        $service = $this->makeService($organization, ['name' => 'Kontrolni pregled', 'duration_min' => 30]);

        return compact('organization', 'user', 'location', 'provider', 'engagement', 'service');
    }

    protected function makeMember(Organization $organization, Role $role): User
    {
        $user = User::create([
            'email' => $role->value.'-'.Str::random(8).'@example.test',
            'password_hash' => bcrypt('secret'),
            'locale' => 'bs',
        ]);

        OrganizationMembership::create([
            'organization_id' => $organization->id,
            'user_id' => $user->id,
            'role' => $role->value,
            'active_from' => now()->subDay()->toDateString(),
        ]);

        return $user;
    }

    /**
     * @param  Practice  $practice
     */
    protected function actAs(array $practice): void
    {
        $this->actingAs($practice['user']);
        app(TenantContext::class)->set($practice['organization']->id);
        app(CurrentUserContext::class)->set($practice['user']->id);
    }

    protected function makePatient(Organization $organization, string $name): PatientIdentity
    {
        $patient = PatientIdentity::create([
            'legal_name_enc' => EncryptedBinary::encrypt($name),
        ]);

        app(TenantContext::class)->runFor(
            $organization->id,
            fn () => PracticeRelationship::create([
                'organization_id' => $organization->id,
                'patient_identity_id' => $patient->id,
                'status' => 'active',
            ]),
        );

        return $patient;
    }

    /**
     * Sljedeci dan u 10:00 po lokalnom vremenu lokacije — uvijek u buducnosti i u radnom vremenu.
     */
    protected function tomorrowAt(string $time = '10:00'): CarbonImmutable
    {
        return CarbonImmutable::parse('tomorrow '.$time, 'Europe/Sarajevo');
    }

    /**
     * @param  Practice  $practice
     */
    protected function bookFor(array $practice, PatientIdentity $patient, CarbonImmutable $start): Appointment
    {
        return app(BookingService::class)->confirm(
            $practice['service'],
            $practice['location'],
            $practice['engagement'],
            $start,
            $start->addMinutes(30),
            $patient->id,
        );
    }
}
