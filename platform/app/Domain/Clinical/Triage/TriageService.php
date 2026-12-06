<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Triage;

use App\Domain\Clinical\Shared\EncryptedBinary;
use App\Domain\Directory\Search\Coordinates;
use App\Domain\Emergency\RedFlagEvaluator;
use App\Models\TriageAssessment;

/**
 * T601-T605, T905 — jedina ulazna tačka za "AI trijažu". NEMA HTTP klijenta niti poziva prema
 * eksternom AI provajderu: v1 je deterministički rules engine, ne LLM (Ustav §1, plan.md "AI
 * trijaža"). `model_name`/`model_version`/`prompt_version` su pripremljeni za BUDUĆI stvaran
 * model, ali danas doslovno bilježe "rules-engine"/"v1"/"v1" (T604).
 *
 * Redoslijed koraka je fiksan i namjeran:
 *   1. App\Domain\Emergency\RedFlagEvaluator (VEĆ izgrađen/testiran, ponovo korišten — ne
 *      dupliran) UVIJEK prvi. Crvena zastavica pobjeđuje bilo koje drugo pravilo (T601 "crvena
 *      zastavica uvijek nudi hitnu uputu i telefonski kontakt, nikad samo 'nastavi popunjavati'").
 *   2. Tek ako nema crvene zastavice, App\Domain\Clinical\Triage\TriageRules klasifikuje
 *      kategoriju/hitnost/specijalnost.
 *   3. Sirovi unos (slobodan tekst + strukturisani odgovori) se šifruje (EncryptedBinary) prije
 *      upisa u `input_enc` — nikad plain text u bazi.
 *   4. Strukturisan izlaz prolazi TriageOutputValidator PRIJE upisa (fail-fast — ne čuvaj
 *      neispravan oblik, T602).
 *   5. TriageEmergencyHandoff računa `emergency_routing` NA ČITANJU (ne persistuje se
 *      redundantno u `output`) i TriageAssessmentResult strukturno garantuje da crvena
 *      zastavica nikad ne napusti ovaj servis bez popunjenog emergency routinga (T905).
 */
final class TriageService
{
    private const string MODEL_NAME = 'rules-engine';

    private const string MODEL_VERSION = 'v1';

    private const string PROMPT_VERSION = 'v1';

    public function __construct(
        private readonly RedFlagEvaluator $redFlagEvaluator,
        private readonly TriageRules $rules,
        private readonly TriageOutputValidator $validator,
        private readonly TriageEmergencyHandoff $handoff,
    ) {}

    /**
     * @param  array<string, mixed>|null  $structuredAnswers  T602 PII minimizacija: OVAJ NIZ
     *                                                        NIKAD ne smije sadržavati ime/kontakt/identifikacione podatke — samo klinički
     *                                                        relevantne odgovore (bol, oticanje, temperatura...). Pozivalac (budući HTTP sloj)
     *                                                        je odgovoran da ovdje ne proslijedi takva polja; ova klasa ih ni ne traži niti ih
     *                                                        prosljeđuje dalje u `output`.
     * @param  string|null  $organizationId  Nullable — trijaža može nastati prije nego pacijent
     *                                       izabere ordinaciju (App\Models\TriageAssessment docblock).
     * @param  string|null  $patientIdentityId  Nullable — trijaža može biti anonimna.
     * @param  Coordinates|null  $origin  Poznata lokacija pacijenta u trenutku trijaže, AKO
     *                                    postoji (T905) — NIKAD se ne persistuje (ADR-0009), koristi se samo prolazno za
     *                                    EmergencyRouter::route().
     */
    public function assess(
        string $freeText,
        ?array $structuredAnswers,
        ?string $organizationId,
        ?string $patientIdentityId,
        ?Coordinates $origin = null,
        ?string $language = null,
    ): TriageAssessmentResult {
        $redFlag = $this->redFlagEvaluator->evaluate($freeText);

        $output = $redFlag->isRedFlag
            ? $this->redFlagOutput($redFlag->reasonCode)
            : $this->rules->classify($freeText, $structuredAnswers)->toOutputArray();

        $this->validator->validate($output);

        $assessment = TriageAssessment::create([
            'organization_id' => $organizationId,
            'patient_identity_id' => $patientIdentityId,
            'input_enc' => EncryptedBinary::encrypt($this->composeRawInput($freeText, $structuredAnswers)),
            'output' => $output,
            'urgency' => $output['urgency'],
            'model_name' => self::MODEL_NAME,
            'model_version' => self::MODEL_VERSION,
            'prompt_version' => self::PROMPT_VERSION,
            'reviewed_by' => null,
            'reviewed_at' => null,
        ]);

        $emergencyRouting = $this->handoff->routeIfRedFlag($redFlag->isRedFlag, $origin, $language);

        return new TriageAssessmentResult($assessment, $redFlag->isRedFlag, $emergencyRouting);
    }

    /**
     * @return array{category: string, urgency: string, specialty: string, rationale: string, confidence: float, duration_range: null}
     */
    private function redFlagOutput(?string $reasonCode): array
    {
        return [
            'category' => 'urgent_medical_red_flag',
            'urgency' => TriageUrgency::Emergency->value,
            'specialty' => 'emergency_medical',
            'rationale' => sprintf(
                'Crvena zastavica (%s) — usmjereno na hitnu pomoć, ne na obično zakazivanje (Ustav §1).',
                $reasonCode ?? 'nepoznat razlog',
            ),
            // Crvena zastavica nije statistička procjena, isto obrazloženje kao
            // TriageRules::build() — 1.0 znači "pravilo je jednoznačno pogodilo ulaz".
            'confidence' => 1.0,
            'duration_range' => null,
        ];
    }

    /**
     * @param  array<string, mixed>|null  $structuredAnswers
     */
    private function composeRawInput(string $freeText, ?array $structuredAnswers): string
    {
        return json_encode(
            ['symptom_summary' => $freeText, 'answers' => $structuredAnswers ?? []],
            JSON_THROW_ON_ERROR,
        );
    }
}
