<?php

declare(strict_types=1);

namespace App\Domain\Identity;

use App\Models\EngagementSchedule;
use App\Models\Location;
use App\Models\LocationOpeningHour;
use App\Models\OrganizationMembership;
use App\Models\Provider;
use App\Models\ProviderEngagement;
use App\Models\User;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use App\Support\Authorization\Role;
use Illuminate\Support\Facades\DB;

/**
 * Vlasnik ordinacije koji je i stomatolog (cest slucaj u malim ordinacijama): jednim korakom
 * dobija profil stomatologa vezan za svoj nalog, ulogu `dentist` u ordinaciji i angazman na
 * lokaciji sa radnim vremenom preuzetim iz radnog vremena lokacije. Tako se pojavljuje u
 * kalendaru, prima termine i potpisuje nalaze kao autor, a i dalje vidi sve kao vlasnik
 * (prava su unija aktivnih uloga, AccessEvaluator).
 */
final class OwnerAsDentistService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Profil stomatologa prijavljenog korisnika koji RADI u ovoj ordinaciji, ili null.
     */
    public static function providerFor(User $user, string $organizationId): ?Provider
    {
        $provider = Provider::query()->where('user_id', $user->id)->first();

        if (! $provider instanceof Provider) {
            return null;
        }

        $works = ProviderEngagement::query()
            ->where('provider_id', $provider->id)
            ->where('organization_id', $organizationId)
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', now()->toDateString()))
            ->exists();

        return $works ? $provider : null;
    }

    public function enable(User $user, Location $location, string $displayName, ?string $title = null, string $relationshipType = 'owner'): Provider
    {
        return DB::transaction(function () use ($user, $location, $displayName, $title, $relationshipType): Provider {
            $provider = Provider::query()->firstOrCreate(
                ['user_id' => $user->id],
                ['display_name' => trim($displayName), 'professional_title' => $title !== null && trim($title) !== '' ? trim($title) : null],
            );

            OrganizationMembership::query()->firstOrCreate(
                ['organization_id' => $location->organization_id, 'user_id' => $user->id, 'role' => Role::Dentist->value],
                ['active_from' => now()->toDateString(), 'permissions' => []],
            );

            $engagement = ProviderEngagement::query()
                ->where('provider_id', $provider->id)
                ->where('location_id', $location->id)
                ->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', now()->toDateString()))
                ->first();

            if (! $engagement instanceof ProviderEngagement) {
                $engagement = ProviderEngagement::query()->create([
                    'provider_id' => $provider->id,
                    'organization_id' => $location->organization_id,
                    'location_id' => $location->id,
                    'relationship_type' => $relationshipType,
                    'role' => 'dentist',
                    'starts_on' => now()->toDateString(),
                    'booking_enabled' => true,
                    'accepting_new_patients' => true,
                ]);

                // Radno vrijeme stomatologa = trenutno radno vrijeme lokacije (moze se kasnije
                // promijeniti u angazmanu).
                $hours = LocationOpeningHour::query()
                    ->where('location_id', $location->id)
                    ->whereNotNull('opens_at')
                    ->whereRaw('effective_range @> current_date')
                    ->get();

                foreach ($hours as $hour) {
                    EngagementSchedule::query()->create([
                        'organization_id' => $location->organization_id,
                        'engagement_id' => $engagement->id,
                        'location_id' => $location->id,
                        'weekday' => $hour->weekday,
                        'starts_at' => $hour->opens_at,
                        'ends_at' => $hour->closes_at,
                    ]);
                }
            }

            $this->audit->record(new AuditEvent(
                action: 'provider.owner_enabled_as_dentist',
                resourceType: 'providers',
                resourceId: (string) $provider->id,
                patientIdentityId: null,
                purpose: 'administration',
                consentGrantId: null,
                result: 'success',
                context: ['location_id' => $location->id],
                actorUserId: $user->id,
                actingOrganizationId: $location->organization_id,
            ));

            return $provider;
        });
    }
}
