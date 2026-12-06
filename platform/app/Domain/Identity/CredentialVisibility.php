<?php

declare(strict_types=1);

namespace App\Domain\Identity;

use App\Enums\VerificationStatus;
use App\Models\Provider;
use App\Models\ProviderCredential;
use Illuminate\Database\Eloquent\Collection;

/**
 * tasks.md T108 acceptance: "certifikat/članstvo se prikazuje javno samo kad je `public = true`
 * i verifikovan" — DENTIST-PROFILES.md "Pravila sadržaja": tvrdnje poput certifikata i članstva
 * moraju biti povezane sa verifikovanim dokazom, pa sam `public` flag NIKAD nije dovoljan za
 * javni prikaz (isti duh kao T107 "kritične tvrdnje nisu javne prije statusa verified" za
 * licence i LanguageVerificationService distinkcija samodeklarisano-vs-verifikovano za jezike).
 *
 * Svaki budući javni prezenter (npr. PublicProfileService::presentProvider) MORA filtrirati
 * credential-e kroz ovaj servis umjesto da ponavlja uslov — pravilo živi na jednom mjestu.
 */
final class CredentialVisibility
{
    /**
     * Jedina definicija pravila javne vidljivosti credential-a: `public = true` I
     * `verification_status = verified`. Pending/rejected NIKAD nije javno, ma šta `public` kaže.
     */
    public function isPubliclyVisible(ProviderCredential $credential): bool
    {
        return $credential->public
            && $credential->verification_status === VerificationStatus::Verified;
    }

    /**
     * Samo javno prikazivi credential-i datog stomatologa — filter ide u SQL (ne in-memory)
     * da nijedan ne-javni red nikad ne napusti bazu na javnom putu.
     *
     * @return Collection<int, ProviderCredential>
     */
    public function publiclyVisibleFor(Provider $provider): Collection
    {
        return $provider->credentials()
            ->where('public', true)
            ->where('verification_status', VerificationStatus::Verified->value)
            ->orderBy('title')
            ->get();
    }
}
