<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Record;

use App\Domain\Clinical\Shared\ClinicalEventMetadata;
use App\Enums\ClinicalRecordStatus;
use App\Models\Encounter;
use Carbon\CarbonImmutable;
use LogicException;

/**
 * data-model.md sekcija 05 / T204: encounter je kontekst posjete. Encounter NEMA supersedes_id
 * (schema.sql sekcija 05) — jednom potpisan, ne moze se dalje "ispravljati" kao klinicka
 * biljeska; ono sto se dogodilo tokom posjete se dokumentuje kroz ClinicalNote/ToothEvent/itd.
 * koji SVOJ supersedes_id lanac imaju.
 */
final class EncounterService
{
    public function __construct(
        private readonly VersionedRecordService $versioned = new VersionedRecordService,
    ) {}

    public function open(
        string $organizationId,
        string $patientIdentityId,
        string $providerId,
        ?string $locationId = null,
        ?CarbonImmutable $startedAt = null,
    ): Encounter {
        $startedAt ??= CarbonImmutable::now();

        // spec.md US-03 acceptance: "svaki encounter ima autora (author_provider_id), ordinaciju
        // i vrijeme" — provider je autor posjete.
        ClinicalEventMetadata::assertComplete($organizationId, $providerId, $startedAt);

        return Encounter::create([
            'organization_id' => $organizationId,
            'patient_identity_id' => $patientIdentityId,
            'provider_id' => $providerId,
            'location_id' => $locationId,
            'started_at' => $startedAt,
            'status' => ClinicalRecordStatus::Draft,
        ]);
    }

    public function close(Encounter $encounter, ?CarbonImmutable $endedAt = null): Encounter
    {
        $this->versioned->assertMutable($encounter, 'status');

        $encounter->ended_at = $endedAt ?? CarbonImmutable::now();
        $encounter->save();

        return $encounter;
    }

    /**
     * Potpisivanje je jednosmjerno — potpisan encounter se vise ne moze reotvoriti ni mijenjati
     * (Ustav §4).
     */
    public function sign(Encounter $encounter): Encounter
    {
        if ($encounter->ended_at === null) {
            throw new LogicException('Encounter mora biti zatvoren (ended_at) prije potpisivanja.');
        }

        $this->versioned->assertMutable($encounter, 'status');

        $encounter->status = ClinicalRecordStatus::Signed;
        $encounter->signed_at = CarbonImmutable::now();
        $encounter->save();

        return $encounter;
    }
}
