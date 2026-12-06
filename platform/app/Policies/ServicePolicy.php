<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Tenancy\TenantMembershipChecker;
use App\Models\Service;
use App\Models\User;
use App\Support\Authorization\Role;
use App\Support\Tenancy\TenantContext;

/**
 * tasks.md T301 — katalog usluga (naziv, trajanje, buffer, booking_mode,
 * emergency_reserve_slots_per_day) je organizaciona/poslovna konfiguracija koja definiše PRAVILA
 * zakazivanja za cijelu ordinaciju, ne pojedinačni klinički zapis — isto obrazloženje kao
 * LocationPolicy: EvaluatesAccess (care_relationship/purpose formula) ovdje ne odgovara jer usluga
 * nije vezana za jednog pacijenta.
 *
 * Namjerno owner_admin-only, ne i dentist: RolePermissionMap (app/Support/Authorization) nema
 * zaseban "service_catalog.manage" niti bilo koju Permission koja bi prirodno pokrivala uređivanje
 * kataloga usluga — najbliža, `Permission::AppointmentManage`, dodijeljena je i dentistu, ali ta
 * dozvola pokriva UPRAVLJANJE POJEDINAČNIM terminima (zakazivanje/otkazivanje), ne definisanje
 * trajanja/buffer-a/booking_mode-a koji važe za sve buduće termine te usluge u cijeloj organizaciji.
 * Promjena `duration_min`/`buffer_*`/`booking_mode` mijenja availability račun (AvailabilityEngine)
 * za sve providere odjednom, pa je tretirana kao strukturna konfiguracija ordinacije — isti nivo
 * kao Location/Resource — rezervisana za owner_admin.
 */
final class ServicePolicy
{
    public function __construct(private readonly TenantMembershipChecker $membershipChecker) {}

    public function viewAny(User $user): bool
    {
        return $this->hasOwnerAdminRole($user, $this->actingOrganizationId());
    }

    public function view(User $user, Service $service): bool
    {
        return $this->hasOwnerAdminRole($user, $service->organization_id);
    }

    public function create(User $user): bool
    {
        return $this->hasOwnerAdminRole($user, $this->actingOrganizationId());
    }

    public function update(User $user, Service $service): bool
    {
        return $this->hasOwnerAdminRole($user, $service->organization_id);
    }

    public function delete(User $user, Service $service): bool
    {
        return $this->hasOwnerAdminRole($user, $service->organization_id);
    }

    private function hasOwnerAdminRole(User $user, ?string $organizationId): bool
    {
        if ($organizationId === null) {
            // Ustav §3: bez tenant konteksta nema autorizovanog pristupa.
            return false;
        }

        return in_array(Role::OwnerAdmin, $this->membershipChecker->activeRoles($user, $organizationId), true);
    }

    private function actingOrganizationId(): ?string
    {
        return app(TenantContext::class)->id();
    }

    /**
     * Filament bulk akciju autorizuje IMENOM `deleteAny`; nedostajuca metoda je do
     * strictAuthorization() znacila fail-open (interni review 2026-08-04). Ogledalno
     * prati delete(), samo bez konkretnog reda.
     */
    public function deleteAny(User $user): bool
    {
        return $this->hasOwnerAdminRole($user, $this->actingOrganizationId());
    }
}
