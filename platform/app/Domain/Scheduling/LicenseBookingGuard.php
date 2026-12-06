<?php

declare(strict_types=1);

namespace App\Domain\Scheduling;

use App\Enums\LicenseStatus;
use App\Models\ProviderLicense;
use Carbon\CarbonImmutable;

/**
 * T110 / spec.md US-02A / FR-014 / DENTIST-PROFILES.md "Licenca": "Istekla ili suspendovana
 * licenca automatski zaustavlja javni booking i zahtijeva odluku ordinacije/platforme."
 *
 * Opseg blokade (namjerno ovakav, iz task kartice T110):
 *
 *   - blokira se samo NOVI JAVNI booking (pacijentski portal/marketplace put) — interno
 *     zakazivanje osoblja ('staff' izvor) NIJE blokirano, jer ordinacija mora moci upravljati
 *     svojim kalendarom (npr. prebaciti postojece pacijente) i dok traje odluka o licenci;
 *   - odsustvo licence NE blokira — blokada je definisana nad statusima 'expired'/'suspended',
 *     a workflow verifikacije licenci (T107) je odvojen posao; provider bez ijednog reda u
 *     `provider_licenses` prolazi (vidi i PublicProfilePublisher koji za OBJAVU profila trazi
 *     strozije: bar jednu verifikovanu aktivnu licencu);
 *   - kao zastitna mreza, verifikovana licenca ciji je `expires_on` vec prosao tretira se kao
 *     istekla i kad status jos nije prebacen u 'expired' (statusna kolona se osvjezava
 *     asinhrono/rucno, datum je izvor istine o isteku — isti pristup kao
 *     PublicProfilePublisher::locationHasActiveLicense()).
 */
final class LicenseBookingGuard
{
    /**
     * Izvori koji se smatraju INTERNIM zakazivanjem osoblja. Sve ostalo (patient_portal,
     * buduci marketplace izvori...) tretira se kao javni booking — default-deny, da novi javni
     * kanal ne zaobidje blokadu tiho.
     */
    private const array STAFF_SOURCES = ['staff'];

    public function isPublicSource(string $source): bool
    {
        return ! in_array($source, self::STAFF_SOURCES, true);
    }

    /**
     * @throws InvalidLicenseForBookingException kad pruzalac ima expired/suspended licencu
     */
    public function ensureProviderMayAcceptPublicBooking(string $providerId): void
    {
        $today = CarbonImmutable::now()->toDateString();

        $hasBlockingLicense = ProviderLicense::query()
            ->where('provider_id', $providerId)
            ->where(function ($query) use ($today): void {
                $query
                    ->whereIn('status', [LicenseStatus::Expired, LicenseStatus::Suspended])
                    // Zastitna mreza: verifikovana licenca sa proslim datumom isteka je
                    // sustinski istekla i prije nego neko rucno prebaci status.
                    ->orWhere(function ($q) use ($today): void {
                        $q->where('status', LicenseStatus::Verified)
                            ->whereNotNull('expires_on')
                            ->where('expires_on', '<', $today);
                    });
            })
            ->exists();

        if ($hasBlockingLicense) {
            throw new InvalidLicenseForBookingException(sprintf(
                'Provider %s ima isteklu ili suspendovanu licencu — novi javni booking je blokiran (spec.md US-02A, T110).',
                $providerId,
            ));
        }
    }
}
