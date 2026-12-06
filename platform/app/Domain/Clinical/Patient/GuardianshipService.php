<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Patient;

use App\Models\Guardianship;
use App\Support\Database\Values\DateRange;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * T1202 — starateljski model. Maloljetnik (ward) je patient_identities red; staratelj je ili
 * drugi patient_identity (npr. roditelj koji je i sam pacijent) ili direktno user (portal login
 * bez sopstvenog kartona) — schema.sql CHECK zahtijeva bar jedno od to dvoje.
 *
 * Pristup staratelja prestaje kad valid_range istekne — canAccess() je jedina provjera koju
 * policy sloj (van ovog agenta) treba pozvati prije nego dozvoli pristup kartonu maloljetnika.
 */
final class GuardianshipService
{
    public function grant(
        string $wardPatientIdentityId,
        string $relationship,
        ?string $guardianPatientIdentityId = null,
        ?string $guardianUserId = null,
        ?DateRange $validRange = null,
        ?string $evidenceObjectKey = null,
    ): Guardianship {
        if ($guardianPatientIdentityId === null && $guardianUserId === null) {
            throw new InvalidArgumentException('Guardianship zahtijeva bar jedan tip staratelja (guardian_patient_identity_id ili guardian_user_id).');
        }

        return Guardianship::create([
            'patient_identity_id' => $wardPatientIdentityId,
            'guardian_patient_identity_id' => $guardianPatientIdentityId,
            'guardian_user_id' => $guardianUserId,
            'relationship' => $relationship,
            'valid_range' => $validRange ?? new DateRange(CarbonImmutable::today(), null),
            'evidence_object_key' => $evidenceObjectKey,
        ]);
    }

    /**
     * Promjena starateljstva: zatvara stari odnos (gornja granica valid_range postaje
     * $effectiveFrom) i otvara novi od istog datuma. Stari red se NE brise — istorijski trag
     * ostaje u bazi.
     */
    public function transfer(
        Guardianship $current,
        string $newRelationship,
        ?string $newGuardianPatientIdentityId,
        ?string $newGuardianUserId,
        ?CarbonImmutable $effectiveFrom = null,
    ): Guardianship {
        $effectiveFrom ??= CarbonImmutable::today();

        $current->valid_range = new DateRange($current->valid_range->start, $effectiveFrom, true, false);
        $current->save();

        return $this->grant(
            $current->patient_identity_id,
            $newRelationship,
            $newGuardianPatientIdentityId,
            $newGuardianUserId,
            new DateRange($effectiveFrom, null),
        );
    }

    /**
     * Pristup staratelja prestaje kad valid_range istekne (gornja granica je EKSKLUZIVNA —
     * DateRangeCast dokumentuje da PostgreSQL kanonizuje daterange na poluotvoren oblik).
     */
    public function canAccess(Guardianship $guardianship, ?CarbonImmutable $asOf = null): bool
    {
        $asOf ??= CarbonImmutable::now();
        $range = $guardianship->valid_range;

        if ($range->start !== null && $asOf->lt($range->start)) {
            return false;
        }

        if ($range->end !== null && $asOf->gte($range->end)) {
            return false;
        }

        return true;
    }

    /**
     * @return list<Guardianship> aktivni starateljski odnosi za dato dijete na dati datum
     */
    public function activeGuardiansFor(string $wardPatientIdentityId, ?CarbonImmutable $asOf = null): array
    {
        $asOf ??= CarbonImmutable::now();

        return array_values(
            Guardianship::query()
                ->where('patient_identity_id', $wardPatientIdentityId)
                ->get()
                ->filter(fn (Guardianship $guardianship): bool => $this->canAccess($guardianship, $asOf))
                ->all()
        );
    }
}
