<?php

declare(strict_types=1);

namespace App\Domain\Marketplace;

use App\Enums\LicenseStatus;
use App\Models\ProviderEngagement;
use App\Models\PublicProfile;
use Carbon\CarbonImmutable;

/**
 * Publikacioni workflow javnog profila (T501, `spec.md` US-09):
 *   - "samo verifikovani profili mogu biti javni" -> `public_profiles.verified_at` mora biti
 *     postavljen prije nego `published` postane true;
 *   - "istekla ili suspendovana licenca zaustavlja javni booking" (US-02A acceptance,
 *     DENTIST-PROFILES.md "Licenca") -> objava zahtijeva bar jednu VERIFIKOVANU i aktivnu
 *     (neisteklu) licencu medju stomatolozima angazovanim na toj lokaciji.
 */
final readonly class PublicProfilePublisher
{
    /**
     * @throws UnverifiedProfileException
     * @throws ExpiredOrSuspendedLicenseException
     */
    public function publish(PublicProfile $profile): void
    {
        if ($profile->verified_at === null) {
            throw new UnverifiedProfileException(sprintf(
                'PublicProfile %s nema verified_at — samo verifikovani profili mogu biti javni (spec.md US-09).',
                $profile->id,
            ));
        }

        if ($profile->location_id !== null && ! $this->locationHasActiveLicense($profile->location_id)) {
            throw new ExpiredOrSuspendedLicenseException(sprintf(
                'PublicProfile %s: nijedan angazovani stomatolog nema verifikovanu aktivnu licencu — '.
                'istekla/suspendovana licenca zaustavlja javni booking (US-02A).',
                $profile->id,
            ));
        }

        $profile->forceFill(['published' => true])->save();
    }

    public function unpublish(PublicProfile $profile): void
    {
        $profile->forceFill(['published' => false])->save();
    }

    /**
     * Izlozeno za koriscenje iz Scheduling/booking domena (van naseg opsega): javni booking na
     * ovoj lokaciji smije biti ponudjen samo dok ovaj uslov vazi.
     */
    public function locationAllowsPublicBooking(string $locationId): bool
    {
        return $this->locationHasActiveLicense($locationId);
    }

    private function locationHasActiveLicense(string $locationId): bool
    {
        $today = CarbonImmutable::now()->toDateString();

        return ProviderEngagement::withoutTenantScope()
            ->where('location_id', $locationId)
            ->whereHas('provider.licenses', function ($query) use ($today): void {
                $query->where('status', LicenseStatus::Verified)
                    ->where(function ($q) use ($today): void {
                        $q->whereNull('expires_on')->orWhere('expires_on', '>=', $today);
                    });
            })
            ->exists();
    }
}
