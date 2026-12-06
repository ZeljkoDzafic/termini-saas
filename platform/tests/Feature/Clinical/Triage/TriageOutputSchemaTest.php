<?php

declare(strict_types=1);

namespace Tests\Feature\Clinical\Triage;

use App\Domain\Clinical\Shared\EncryptedBinary;
use App\Domain\Clinical\Triage\TriageOutputValidationException;
use App\Domain\Clinical\Triage\TriageOutputValidator;
use App\Domain\Clinical\Triage\TriageService;
use App\Models\TriageAssessment;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * T602 "model ne dobija nepotrebne identifikacione podatke ... izlaz je strukturisan
 * (kategorija, hitnost, raspon trajanja, specijalnost, obrazloženje i confidence) i prolazi JSON
 * schema validaciju". Dokazuje: (a) obavezan oblik `TriageAssessment.output`, (b) da PII (ime,
 * telefon, kontakt pacijenta) NIKAD ne završi u `output` — samo u šifrovanom `input_enc` — i (c)
 * da je `input_enc` stvarno šifrovan (nije plain text) a dekriptuje se u originalan sadržaj.
 */
final class TriageOutputSchemaTest extends TestCase
{
    use DatabaseTransactions;

    public function test_output_has_all_required_keys_with_correct_types(): void
    {
        $result = app(TriageService::class)->assess(
            freeText: 'Umjeren bol posljednja dva dana.',
            structuredAnswers: ['pain_intensity' => 5],
            organizationId: null,
            patientIdentityId: null,
        );

        $output = $result->assessment->output;

        $this->assertIsString($output['category']);
        $this->assertNotSame('', $output['category']);
        $this->assertIsString($output['urgency']);
        $this->assertIsString($output['specialty']);
        $this->assertIsString($output['rationale']);
        // NAPOMENA: PHP json_encode() bez JSON_PRESERVE_ZERO_FRACTION (Eloquent 'array' cast ga
        // ne koristi) pretvara cijeli-broj float (npr. 1.0) u JSON "1", koji se nazad dekodira
        // kao PHP int — zato je ovdje tolerantno na int|float, isto sto i
        // TriageOutputValidator::requireConfidence() namjerno prihvata iz istog razloga.
        $this->assertTrue(
            is_int($output['confidence']) || is_float($output['confidence']),
            'confidence mora biti broj (int ili float).',
        );
        $this->assertGreaterThanOrEqual(0.0, $output['confidence']);
        $this->assertLessThanOrEqual(1.0, $output['confidence']);
        $this->assertArrayHasKey('duration_range', $output);
    }

    public function test_output_never_contains_pii_even_when_free_text_looks_like_contact_info(): void
    {
        $freeText = 'Zovem se Ana Anic, moj broj je 061-111-222, jak bol u zubu.';

        $result = app(TriageService::class)->assess(
            freeText: $freeText,
            structuredAnswers: ['pain_intensity' => 8],
            organizationId: null,
            patientIdentityId: null,
        );

        $output = $result->assessment->output;

        foreach (['name', 'full_name', 'legal_name', 'contact', 'phone', 'email', 'patient_identity_id', 'date_of_birth', 'address'] as $forbiddenKey) {
            $this->assertArrayNotHasKey($forbiddenKey, $output);
        }

        // Slobodan tekst pacijenta se NIKAD ne prepisuje doslovno u strukturisan izlaz — rationale
        // je uvijek unaprijed definisana šablonska rečenica (TriageRules::build() /
        // TriageService::redFlagOutput()), ne interpolacija korisnickog unosa.
        $encodedOutput = json_encode($output);
        $this->assertIsString($encodedOutput);
        $this->assertStringNotContainsString('061-111-222', $encodedOutput);
        $this->assertStringNotContainsString('Ana Anic', $encodedOutput);
    }

    public function test_input_enc_is_actually_encrypted_and_decrypts_back_to_original_content(): void
    {
        $freeText = 'Test simptoma za enkripciju.';

        $result = app(TriageService::class)->assess(
            freeText: $freeText,
            structuredAnswers: ['pain_intensity' => 3],
            organizationId: null,
            patientIdentityId: null,
        );

        // NAPOMENA: PDO pgsql vraca `bytea` kolonu kao stream resurs koji se moze citati SAMO
        // JEDNOM (drugo citanje vraca prazan string, ne izuzetak) — zato se ovdje namjerno
        // ucitavaju DVIJE ODVOJENE instance istog reda, jedna za sirovu (ciphertext) provjeru,
        // druga za dekriptovanje, umjesto da se ista ucitana vrijednost cita dva puta.
        $rawAssessment = TriageAssessment::withoutTenantScope()->findOrFail($result->assessment->id);
        $this->assertStringNotContainsString($freeText, (string) EncryptedBinary::normalize($rawAssessment->input_enc));

        $decryptedAssessment = TriageAssessment::withoutTenantScope()->findOrFail($result->assessment->id);
        $decrypted = EncryptedBinary::decrypt($decryptedAssessment->input_enc);
        $this->assertIsString($decrypted);
        $decoded = json_decode($decrypted, true);
        $this->assertIsArray($decoded);
        $this->assertSame($freeText, $decoded['symptom_summary']);
        $this->assertIsArray($decoded['answers']);
        $this->assertSame(3, $decoded['answers']['pain_intensity']);
    }

    public function test_validator_rejects_output_missing_required_field(): void
    {
        $this->expectException(TriageOutputValidationException::class);

        (new TriageOutputValidator)->validate([
            'category' => 'acute_pain',
            'urgency' => 'urgent',
            'specialty' => 'endodontics',
            // 'rationale' nedostaje namjerno
            'confidence' => 1.0,
            'duration_range' => null,
        ]);
    }

    public function test_validator_rejects_confidence_out_of_range(): void
    {
        $this->expectException(TriageOutputValidationException::class);

        (new TriageOutputValidator)->validate([
            'category' => 'acute_pain',
            'urgency' => 'urgent',
            'specialty' => 'endodontics',
            'rationale' => 'test',
            'confidence' => 1.5,
            'duration_range' => null,
        ]);
    }

    public function test_validator_rejects_pii_key_in_output(): void
    {
        $this->expectException(TriageOutputValidationException::class);

        (new TriageOutputValidator)->validate([
            'category' => 'acute_pain',
            'urgency' => 'urgent',
            'specialty' => 'endodontics',
            'rationale' => 'test',
            'confidence' => 1.0,
            'duration_range' => null,
            'phone' => '061-111-222',
        ]);
    }

    public function test_validator_accepts_well_formed_output(): void
    {
        (new TriageOutputValidator)->validate([
            'category' => 'acute_pain',
            'urgency' => 'urgent',
            'specialty' => 'endodontics',
            'rationale' => 'Visok intenzitet bola.',
            'confidence' => 1.0,
            'duration_range' => ['min_minutes' => 30, 'max_minutes' => 45],
        ]);

        $this->addToAssertionCount(1);
    }
}
