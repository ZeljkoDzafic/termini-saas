<?php

declare(strict_types=1);

namespace App\Domain\Crm;

use App\Models\OrganizationPatientRecord;

/**
 * Provjera pri online zakazivanju prijavljenog klijenta. Gost (ime + telefon) nema stabilan
 * identitet pa se ne moze blokirati — za njega ostaje upozorenje osoblju pri potvrdi zahtjeva.
 */
final class ClientBookingGuard
{
    /**
     * @throws OnlineBookingBlockedException
     */
    public function assertMayBookOnline(string $patientIdentityId): void
    {
        if ($this->isBlocked($patientIdentityId)) {
            throw new OnlineBookingBlockedException;
        }
    }

    public function isBlocked(string $patientIdentityId): bool
    {
        return OrganizationPatientRecord::query()
            ->where('patient_identity_id', $patientIdentityId)
            ->where('online_booking_blocked', true)
            ->exists();
    }

    /**
     * Upozorenje za osoblje uz termin/karton, ili null. Koristi se u panelu.
     *
     * @return array{no_shows: int, blocked: bool}|null
     */
    public function warningFor(?string $patientIdentityId): ?array
    {
        if ($patientIdentityId === null) {
            return null;
        }

        $record = OrganizationPatientRecord::query()->where('patient_identity_id', $patientIdentityId)->first();

        if (! $record instanceof OrganizationPatientRecord || ($record->no_show_count === 0 && ! $record->online_booking_blocked)) {
            return null;
        }

        return ['no_shows' => $record->no_show_count, 'blocked' => $record->online_booking_blocked];
    }
}
