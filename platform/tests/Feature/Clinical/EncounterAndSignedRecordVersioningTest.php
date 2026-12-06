<?php

declare(strict_types=1);

namespace Tests\Feature\Clinical;

use App\Domain\Clinical\Patient\PatientRegistrar;
use App\Domain\Clinical\Record\AllergyService;
use App\Domain\Clinical\Record\ClinicalNoteService;
use App\Domain\Clinical\Record\EncounterService;
use App\Domain\Clinical\Record\Exceptions\InvalidCorrectionStateException;
use App\Domain\Clinical\Record\Exceptions\SignedRecordImmutableException;
use App\Domain\Clinical\Record\VersionedRecordService;
use App\Domain\Clinical\Shared\MissingClinicalEventMetadataException;
use App\Enums\ClinicalRecordStatus;
use App\Models\ClinicalNote;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Feature\Availability\Support\BookingFixtures;
use Tests\TestCase;

/**
 * T203/T204, Ustav §4 ("potpisan klinicki zapis se ne mijenja"): dokazuje da kriticna alergija
 * zavrsi na vrhu organization_patient_records.alerts_summary, da svaki klinicki dogadjaj ima
 * autora/ordinaciju/vrijeme, da se potpisan zapis (Encounter/ClinicalNote) ne moze direktno
 * mijenjati (SignedRecordImmutableException), i da korekcija potpisanog zapisa pravi NOVI red sa
 * supersedes_id dok original ostaje netaknut osim status kolone.
 */
final class EncounterAndSignedRecordVersioningTest extends TestCase
{
    use BookingFixtures;
    use DatabaseTransactions;

    public function test_critical_allergy_is_sorted_to_top_of_alerts_summary(): void
    {
        $organization = $this->makeOrganization();
        $provider = $this->makeProvider();
        app(TenantContext::class)->set($organization->id);

        $record = (new PatientRegistrar)->register(['legal_name' => 'Test Pacijent'], $organization->id);

        $allergyService = new AllergyService;

        // Non-kriticna alergija je zabiljezena PRIJE kriticne (hronoloski prva), a ipak mora
        // zavrsiti ISPOD kriticne u sazetku (spec.md US-03: "kriticna alergija na vrhu kartona").
        $allergyService->record(
            $organization->id,
            $record->patient_identity_id,
            'Polen',
            $provider->id,
            criticality: 'low',
            recordedAt: CarbonImmutable::now()->subDay(),
        );
        $allergyService->record(
            $organization->id,
            $record->patient_identity_id,
            'Penicilin',
            $provider->id,
            criticality: 'high',
            recordedAt: CarbonImmutable::now(),
        );

        $fresh = $record->fresh();
        $this->assertNotNull($fresh);

        /** @var list<array{type: string, text: string, criticality: string|null, critical: bool, recorded_at: string}> $summary */
        $summary = $fresh->alerts_summary;
        $this->assertCount(2, $summary);
        $this->assertSame('Penicilin', $summary[0]['text']);
        $this->assertTrue($summary[0]['critical']);
        $this->assertSame('Polen', $summary[1]['text']);
        $this->assertFalse($summary[1]['critical']);
    }

    public function test_clinical_records_carry_author_organization_and_timestamp(): void
    {
        $organization = $this->makeOrganization();
        $provider = $this->makeProvider();
        app(TenantContext::class)->set($organization->id);

        $record = (new PatientRegistrar)->register(['legal_name' => 'Test Pacijent'], $organization->id);

        $encounter = (new EncounterService)->open($organization->id, $record->patient_identity_id, $provider->id);
        $this->assertSame($organization->id, $encounter->organization_id);
        $this->assertSame($provider->id, $encounter->provider_id);
        // started_at je NOT NULL u bazi (nema DB default) — asertacija dokazuje da je servis
        // stvarno upisao realno vrijeme, ne samo da kolona propusta null.
        $this->assertGreaterThan(CarbonImmutable::now()->subMinute(), $encounter->started_at);

        $note = (new ClinicalNoteService)->draft(
            $organization->id,
            $record->patient_identity_id,
            $provider->id,
            'progress',
            'Sadrzaj biljeske',
            $encounter->id,
        );
        $this->assertSame($organization->id, $note->organization_id);
        $this->assertSame($provider->id, $note->author_provider_id);
        // created_at nema Eloquent $timestamps upravljanje (kolona ima DB DEFAULT now()) — u
        // memoriji odmah nakon create() namjerno nije popunjena dok se model ne osvjezi iz baze
        // (vidi ClinicalNote::$timestamps=false); fresh() dokazuje da je DB default stvarno upisan.
        $this->assertNotNull($note->fresh()?->created_at);

        $allergy = (new AllergyService)->record($organization->id, $record->patient_identity_id, 'Penicilin', $provider->id);
        $this->assertSame($organization->id, $allergy->organization_id);
        $this->assertSame($provider->id, $allergy->recorded_by);
        $this->assertGreaterThan(CarbonImmutable::now()->subMinute(), $allergy->recorded_at);
    }

    public function test_missing_author_is_rejected_before_any_row_is_written(): void
    {
        $organization = $this->makeOrganization();
        app(TenantContext::class)->set($organization->id);

        $record = (new PatientRegistrar)->register(['legal_name' => 'Test Pacijent'], $organization->id);

        $this->expectException(MissingClinicalEventMetadataException::class);
        (new EncounterService)->open($organization->id, $record->patient_identity_id, '');
    }

    /**
     * CORE TEST (Ustav §4): potpisan Encounter se ne moze direktno mijenjati kroz
     * VersionedRecordService — jedini dalji put je nova verzija/korekcija drugog zapisa u lancu
     * (encounters nema supersedes_id, vidi klasni komentar EncounterService).
     */
    public function test_signed_encounter_cannot_be_updated_directly(): void
    {
        $organization = $this->makeOrganization();
        $provider = $this->makeProvider();
        app(TenantContext::class)->set($organization->id);

        $record = (new PatientRegistrar)->register(['legal_name' => 'Test Pacijent'], $organization->id);

        $encounterService = new EncounterService;
        $encounter = $encounterService->open($organization->id, $record->patient_identity_id, $provider->id);
        $encounterService->close($encounter);
        $signed = $encounterService->sign($encounter);

        $this->assertSame(ClinicalRecordStatus::Signed, $signed->status);
        $this->assertNotNull($signed->signed_at);

        $this->expectException(SignedRecordImmutableException::class);
        (new VersionedRecordService)->update($signed, ['location_id' => null], 'status');
    }

    public function test_signing_an_already_signed_encounter_throws(): void
    {
        $organization = $this->makeOrganization();
        $provider = $this->makeProvider();
        app(TenantContext::class)->set($organization->id);

        $record = (new PatientRegistrar)->register(['legal_name' => 'Test Pacijent'], $organization->id);

        $encounterService = new EncounterService;
        $encounter = $encounterService->open($organization->id, $record->patient_identity_id, $provider->id);
        $encounterService->close($encounter);
        $encounterService->sign($encounter);

        $this->expectException(SignedRecordImmutableException::class);
        $encounterService->sign($encounter);
    }

    /**
     * CORE TEST (Ustav §4): potpisana klinicka biljeska se ne moze direktno mijenjati — pokusaj
     * update()-a kroz VersionedRecordService mora glasno pasti, ne tiho uspjeti/no-op-ovati.
     */
    public function test_signed_clinical_note_cannot_be_updated_directly(): void
    {
        $organization = $this->makeOrganization();
        $provider = $this->makeProvider();
        app(TenantContext::class)->set($organization->id);

        $record = (new PatientRegistrar)->register(['legal_name' => 'Test Pacijent'], $organization->id);

        $noteService = new ClinicalNoteService;
        $note = $noteService->draft($organization->id, $record->patient_identity_id, $provider->id, 'progress', 'Prvobitni sadrzaj');
        $signed = $noteService->sign($note);

        $this->assertSame(ClinicalRecordStatus::Signed, $signed->status);

        $this->expectException(SignedRecordImmutableException::class);
        (new VersionedRecordService)->update($signed, ['note_type' => 'anamnesis'], 'status');
    }

    public function test_draft_clinical_note_can_still_be_updated_directly(): void
    {
        $organization = $this->makeOrganization();
        $provider = $this->makeProvider();
        app(TenantContext::class)->set($organization->id);

        $record = (new PatientRegistrar)->register(['legal_name' => 'Test Pacijent'], $organization->id);

        $noteService = new ClinicalNoteService;
        $note = $noteService->draft($organization->id, $record->patient_identity_id, $provider->id, 'progress', 'Prvobitni sadrzaj');

        /** @var ClinicalNote $updated */
        $updated = (new VersionedRecordService)->update($note, ['note_type' => 'anamnesis'], 'status');

        $this->assertSame('anamnesis', $updated->fresh()?->note_type);
    }

    /**
     * CORE TEST (Ustav §4): korekcija potpisane biljeske pravi NOVI red sa supersedes_id ka
     * originalu, autorom i vremenom korekcije; original ostaje bajt-identican osim status kolone
     * (sadrzaj originala i dalje dekriptuje na 'Prvobitni sadrzaj').
     */
    public function test_correcting_a_signed_note_creates_new_row_with_supersedes_id(): void
    {
        $organization = $this->makeOrganization();
        $authorA = $this->makeProvider();
        $authorB = $this->makeProvider();
        app(TenantContext::class)->set($organization->id);

        $record = (new PatientRegistrar)->register(['legal_name' => 'Test Pacijent'], $organization->id);

        $noteService = new ClinicalNoteService;
        $note = $noteService->draft($organization->id, $record->patient_identity_id, $authorA->id, 'progress', 'Prvobitni sadrzaj');
        $signed = $noteService->sign($note);

        $corrected = $noteService->correct($signed, 'Ispravljeni sadrzaj', $authorB->id);

        $this->assertNotSame($signed->id, $corrected->id);
        $this->assertSame($signed->id, $corrected->supersedes_id);
        $this->assertSame(ClinicalRecordStatus::Signed, $corrected->status);
        $this->assertSame($authorB->id, $corrected->author_provider_id);
        $this->assertNotNull($corrected->signed_at);
        $this->assertSame('Ispravljeni sadrzaj', $noteService->decryptContent($corrected));

        /** @var ClinicalNote $originalFresh */
        $originalFresh = ClinicalNote::query()->findOrFail($signed->id);
        $this->assertSame(ClinicalRecordStatus::Corrected, $originalFresh->status);
        $this->assertSame($authorA->id, $originalFresh->author_provider_id);
        $this->assertSame('Prvobitni sadrzaj', $noteService->decryptContent($originalFresh));
    }

    public function test_correcting_a_draft_note_throws_invalid_correction_state(): void
    {
        $organization = $this->makeOrganization();
        $provider = $this->makeProvider();
        app(TenantContext::class)->set($organization->id);

        $record = (new PatientRegistrar)->register(['legal_name' => 'Test Pacijent'], $organization->id);

        $noteService = new ClinicalNoteService;
        $note = $noteService->draft($organization->id, $record->patient_identity_id, $provider->id, 'progress', 'Draft sadrzaj');

        $this->expectException(InvalidCorrectionStateException::class);
        $noteService->correct($note, 'Ispravka', $provider->id);
    }
}
