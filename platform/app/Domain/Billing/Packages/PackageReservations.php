<?php

declare(strict_types=1);

namespace App\Domain\Billing\Packages;

use App\Domain\Billing\Plans\EntitlementService;
use App\Domain\Identity\CurrentUserContext;
use App\Enums\ClientPackageStatus;
use App\Enums\PlanFeature;
use App\Models\Appointment;
use App\Models\ClientPackage;
use App\Models\PackageRedemption;
use Illuminate\Support\Facades\DB;

/**
 * Automatsko trosenje termina iz paketa (spec 004 X19 / spec 003 T-09): pri potvrdi termina klijentu
 * sa aktivnim paketom za tu uslugu rezervise se jedan termin (`reserve`, -1), a pri otkazivanju se
 * vraca (`release`, +1). No-show NE vraca termin. Racun termina se kasnije zatvara kroz
 * PackageService::redeem, koji za rezervisan termin upisuje `settle` (0) umjesto drugog umanjenja.
 *
 * Nikad ne baca domenski izuzetak za "nema paketa": zakazivanje ne smije pasti zbog paketa.
 * Paket se bira deterministicki: onaj koji prvi istice, pa najstariji.
 */
final class PackageReservations
{
    public function __construct(
        private readonly EntitlementService $entitlements,
        private readonly CurrentUserContext $user,
    ) {}

    public function reserveFor(Appointment $appointment): ?ClientPackage
    {
        if ($appointment->client_package_id !== null || $appointment->patient_identity_id === null || $appointment->service_id === null) {
            return null;
        }

        if (! $this->entitlements->plan($appointment->organization_id)->hasFeature(PlanFeature::Packages)) {
            return null;
        }

        return DB::transaction(function () use ($appointment): ?ClientPackage {
            $candidate = ClientPackage::query()
                ->where('patient_identity_id', $appointment->patient_identity_id)
                ->where('status', ClientPackageStatus::Active->value)
                ->where('sessions_remaining', '>', 0)
                ->where(fn ($q) => $q->whereNull('service_id')->orWhere('service_id', $appointment->service_id))
                ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', ($appointment->slot->start ?? now())->toIso8601String()))
                ->orderByRaw('expires_at ASC NULLS LAST')
                ->orderBy('created_at')
                ->first();

            if (! $candidate instanceof ClientPackage) {
                return null;
            }

            $locked = ClientPackage::query()->whereKey($candidate->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== ClientPackageStatus::Active || $locked->sessions_remaining < 1) {
                return null;
            }

            $remaining = $locked->sessions_remaining - 1;
            $locked->forceFill([
                'sessions_remaining' => $remaining,
                'status' => $remaining === 0 ? ClientPackageStatus::Exhausted : ClientPackageStatus::Active,
            ])->save();
            $this->log($locked, 'reserve', -1, $remaining, $appointment->id);

            Appointment::query()->whereKey($appointment->id)->update(['client_package_id' => $locked->id]);
            $appointment->client_package_id = $locked->id;
            $appointment->syncOriginalAttribute('client_package_id');

            return $locked;
        });
    }

    /**
     * Vraca rezervisan termin u paket (otkazivanje). Isteklom/otkazanom paketu se ne vraca.
     */
    public function releaseFor(Appointment $appointment): bool
    {
        if ($appointment->client_package_id === null) {
            return false;
        }

        return DB::transaction(function () use ($appointment): bool {
            $locked = ClientPackage::query()->whereKey($appointment->client_package_id)->lockForUpdate()->first();

            Appointment::query()->whereKey($appointment->id)->update(['client_package_id' => null]);
            $appointment->client_package_id = null;
            $appointment->syncOriginalAttribute('client_package_id');

            if (! $locked instanceof ClientPackage
                || ! in_array($locked->status, [ClientPackageStatus::Active, ClientPackageStatus::Exhausted], true)
                || $locked->sessions_remaining >= $locked->sessions_total) {
                return false;
            }

            $remaining = $locked->sessions_remaining + 1;
            $locked->forceFill(['sessions_remaining' => $remaining, 'status' => ClientPackageStatus::Active])->save();
            $this->log($locked, 'release', 1, $remaining, $appointment->id);

            return true;
        });
    }

    private function log(ClientPackage $package, string $type, int $sessions, int $balanceAfter, string $appointmentId): void
    {
        PackageRedemption::create([
            'organization_id' => $package->organization_id,
            'client_package_id' => $package->id,
            'type' => $type,
            'sessions' => $sessions,
            'balance_after' => $balanceAfter,
            'appointment_id' => $appointmentId,
            'created_by_user_id' => $this->user->id(),
        ]);
    }
}
