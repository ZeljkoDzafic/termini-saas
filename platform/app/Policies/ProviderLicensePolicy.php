<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\ProviderLicense;
use App\Models\User;
use App\Policies\Concerns\EvaluatesAccess;
use App\Support\Authorization\Permission;
use App\Support\Authorization\Purpose;

/**
 * db/schema.sql sekcija 02. ProviderLicense NIJE tenant-owned (globalni platformski entitet
 * vezan za Provider, ne za Organization) — verifikacija licenci u punom obimu je platformska
 * administracija (Filament Platform panel, tasks.md T005 "organizacije, licence, moderacija"),
 * van formule tenant_membership/care_relationship koju AccessEvaluator modeluje.
 *
 * Ova policy pokriva ono što formula IZ T004 stvarno dozvoljava: owner/admin ordinacije koja
 * angažuje tog pružaoca može potvrditi/pregledati njegovu licencu u SVOM tenant kontekstu
 * (provider.verify dozvola). Puna platformska superadmin provjera (bez tenant konteksta) je
 * eksplicitno van dosega ovog taska — TODO za T005.
 */
final class ProviderLicensePolicy
{
    use EvaluatesAccess;

    public function view(User $user, ProviderLicense $license): bool
    {
        return $this->decide($user, Permission::ProviderVerify, Purpose::Verification);
    }

    public function verify(User $user, ProviderLicense $license): bool
    {
        return $this->decide($user, Permission::ProviderVerify, Purpose::Verification);
    }
}
