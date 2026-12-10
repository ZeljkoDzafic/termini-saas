<?php

declare(strict_types=1);

namespace App\Domain\Billing;

use App\Models\Appointment;
use App\Models\AppointmentDeposit;
use App\Models\ClientPackage;
use App\Models\PackageRedemption;
use App\Models\PatientIdentity;
use App\Support\Tenancy\CrossTenantAccess;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * Klijentski portal: pregled paketa i avansa (depozita) klijenta kod svih biznisa, READ-ONLY.
 *
 * Finansijski podaci su pod RLS-om biznisa; klijentu ih izlaze samo uske SELECT politike `patient_own_read`
 * (migracija 000090) po `termini.patient_identity_id`, koji se postavlja iz prijavljenog klijenta
 * (`CrossTenantAccess::forPatient`). Nema upisa, a vide se samo vlastiti redovi.
 */
final class PatientFinanceReader
{
    /**
     * @return list<ClientPackage> najnoviji prvi, sa dnevnikom trosenja i biznisom
     */
    public function packages(PatientIdentity $patient, int $limit = 50): array
    {
        return CrossTenantAccess::forPatient($patient->id, static fn (): array => array_values(ClientPackage::withoutTenantScope()
            ->with([
                'organization',
                'redemptions' => static function (Relation $query): void {
                    $query->withoutGlobalScope('tenant');
                },
            ])
            ->where('patient_identity_id', $patient->id)
            ->orderByDesc('created_at')
            ->limit($limit)
            ->get()
            ->all()));
    }

    /**
     * @return list<AppointmentDeposit> najnoviji prvi, sa terminom i biznisom
     */
    public function deposits(PatientIdentity $patient, int $limit = 50): array
    {
        return CrossTenantAccess::forPatient($patient->id, static fn (): array => array_values(AppointmentDeposit::withoutTenantScope()
            ->with([
                'organization',
                'appointment' => static function (Relation $query): void {
                    $query->withoutGlobalScope('tenant');
                },
            ])
            ->whereIn('appointment_id', Appointment::withoutTenantScope()->select('id')->where('patient_identity_id', $patient->id))
            ->orderByDesc('created_at')
            ->limit($limit)
            ->get()
            ->all()));
    }

    /**
     * Ukupno preostalo sesija u aktivnim paketima (za sazetak).
     *
     * @param  list<ClientPackage>  $packages
     */
    public static function remainingSessions(array $packages): int
    {
        $sum = 0;

        foreach ($packages as $package) {
            if ($package->status->value === 'active') {
                $sum += $package->sessions_remaining;
            }
        }

        return $sum;
    }

    /**
     * @param  list<ClientPackage>  $packages
     * @return list<PackageRedemption>
     */
    public static function redemptionsOf(array $packages): array
    {
        $all = [];

        foreach ($packages as $package) {
            foreach ($package->redemptions as $redemption) {
                $all[] = $redemption;
            }
        }

        return $all;
    }
}
