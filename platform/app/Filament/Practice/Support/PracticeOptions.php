<?php

declare(strict_types=1);

namespace App\Filament\Practice\Support;

use App\Domain\Clinical\Shared\EncryptedBinary;
use App\Models\Location;
use App\Models\PatientIdentity;
use App\Models\Provider;
use App\Models\ProviderEngagement;
use App\Models\Service;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Config;

/**
 * Dijeljene opcije za Select polja u Practice panelu (zakazivanje, kalendar, dashboard).
 *
 * Svi upiti idu preko tenant-scoped modela (BelongsToTenant): Location, Service, ProviderEngagement
 * i PracticeRelationship se filtriraju po aktivnoj ordinaciji, a RLS je druga linija odbrane.
 * Provider je globalan (radi u vise ordinacija), pa se do njega uvijek dolazi PREKO angazmana
 * ove ordinacije, nikad direktnim `Provider::query()`.
 */
final class PracticeOptions
{
    /** @return array<string, string> */
    public static function patients(): array
    {
        return PatientIdentity::query()
            ->whereHas('practiceRelationships', fn (Builder $query) => $query->where('status', 'active'))
            ->get()
            ->mapWithKeys(fn (PatientIdentity $patient): array => [$patient->id => self::patientLabel($patient)])
            ->sort()
            ->all();
    }

    public static function patientLabel(?PatientIdentity $patient): string
    {
        if ($patient === null) {
            return PracticeLang::t('practice.common.no_patient');
        }

        $name = EncryptedBinary::decrypt($patient->legal_name_enc);

        return $name !== null && $name !== '' ? $name : PracticeLang::t('practice.common.patient_fallback', ['id' => substr($patient->id, 0, 8)]);
    }

    /** @return array<string, string> */
    public static function locations(): array
    {
        $options = [];

        foreach (Location::query()->orderBy('name')->get(['id', 'name']) as $location) {
            $options[(string) $location->id] = $location->name;
        }

        return $options;
    }

    /**
     * Timezone za "danas" i prikaz kad lokacija nije poznata (config/app.php).
     */
    public static function timezone(): string
    {
        return Config::string('app.timezone');
    }

    public static function defaultLocationId(): ?string
    {
        $id = Location::query()->orderBy('name')->value('id');

        return is_string($id) ? $id : null;
    }

    /**
     * Usluge koje osoblje moze zakazati. `staff_only` je ukljucen (to je upravo osoblje), a
     * `indirect` takodje — kad osoblje zakazuje, ono samo bira tacan termin.
     *
     * @return array<string, string>
     */
    public static function services(): array
    {
        return Service::query()
            ->orderBy('name')
            ->get()
            ->mapWithKeys(fn (Service $service): array => [
                $service->id => PracticeLang::t('practice.appointment.fields.service_option', ['name' => $service->name, 'minutes' => $service->duration_min]),
            ])
            ->all();
    }

    /**
     * Pruzaoci sa aktivnim, bukabilnim angazmanom na datoj lokaciji (ili na bilo kojoj lokaciji
     * ove ordinacije kad je $locationId null).
     *
     * @return array<string, string>
     */
    public static function providers(?string $locationId = null): array
    {
        return self::activeEngagements($locationId)
            ->with('provider')
            ->get()
            ->filter(fn (ProviderEngagement $engagement): bool => $engagement->provider !== null)
            ->mapWithKeys(fn (ProviderEngagement $engagement): array => [
                (string) $engagement->provider_id => (string) $engagement->provider?->display_name,
            ])
            ->sort()
            ->all();
    }

    /**
     * @return list<Provider>
     */
    public static function providerModels(?string $locationId = null): array
    {
        $ids = array_keys(self::providers($locationId));

        if ($ids === []) {
            return [];
        }

        return array_values(Provider::query()->whereIn('id', $ids)->orderBy('display_name')->get()->all());
    }

    public static function engagementFor(string $providerId, string $locationId): ?ProviderEngagement
    {
        return self::activeEngagements($locationId)
            ->where('provider_id', $providerId)
            ->first();
    }

    /**
     * @return Builder<ProviderEngagement>
     */
    private static function activeEngagements(?string $locationId): Builder
    {
        $today = CarbonImmutable::now()->toDateString();

        return ProviderEngagement::query()
            ->where('booking_enabled', true)
            ->when($locationId !== null, fn (Builder $query) => $query->where('location_id', $locationId))
            ->where('starts_on', '<=', $today)
            ->where(fn (Builder $query) => $query->whereNull('ends_on')->orWhere('ends_on', '>=', $today));
    }
}
